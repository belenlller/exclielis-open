<?php

namespace App\Http\Controllers;

use App\Domain\Billing\Services\ReceiptFolioService;
use App\Enums\PaymentMethod;
use App\Models\AuditLog;
use App\Models\IncomeEntry;
use App\Models\Payment;
use App\Models\PaymentCategory;
use App\Models\Study;
use App\Models\StudyCost;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PaymentController extends Controller
{
    /**
     * Nota de venta / recibo imprimible de un pago.
     *
     * Toda cifra proviene de los montos ya persistidos server-side (payments,
     * payment_categories). NO se recalcula nada: la verdad del cobro vive en BD.
     *
     * Pagos sin folio (por ejemplo, importados): se les asigna el folio consecutivo
     * bajo demanda la primera vez que se pide su recibo (ReceiptFolioService).
     */
    public function receipt($id, ReceiptFolioService $folios)
    {
        $payment = Payment::with([
            'branch',
            'collectedBy',
            'categories.studyType',
            'studies.patient',
            'studies.doctor', // médico tratante (lo imprime el recibo)
        ])->findOrFail($id);

        // IDOR por sucursal (revisión 2026-11-23): el Gate `cobrar` va en la ruta; aquí, que el pago
        // sea de la sucursal del usuario. Antes cualquier sesión veía cualquier recibo (paciente y
        // montos) y además le asignaba folio con solo abrirlo.
        abort_unless(\Illuminate\Support\Facades\Gate::allows('ver-sucursal', $payment->branch_id), 404);

        // Folio de nota de venta: asignación transaccional, idempotente.
        $folios->ensureFolio($payment);

        // Desglose de servicios: cada payment_category es una línea (P.Unit s/IVA).
        // Cant = 1 por categoría (se cobra por estudio/categoría individual).
        $lines = $payment->categories->map(function ($cat) {
            return [
                'concept' => $cat->studyType?->name ?? 'Servicio',
                'unit_price' => (float) $cat->amount, // s/IVA, ya con descuento prorrateado
                'quantity' => 1,
                'amount' => (float) $cat->amount,
            ];
        });

        // Paciente y médico tratante: los del primer estudio asociado al pago.
        $firstStudy = $payment->studies->first();
        $patient = $firstStudy?->patient;
        $referringDoctor = $firstStudy?->doctor;

        return view('payment-receipt', [
            'payment' => $payment,
            'lines' => $lines,
            'patient' => $patient,
            'referringDoctor' => $referringDoctor,
            // Montos derivados estrictamente de lo guardado:
            // subtotal s/IVA es la suma de categorías ANTES de descuento.
            'grossSubtotal' => (float) $payment->subtotal,
            'discount' => (float) $payment->discount_amount,
            'tax' => (float) $payment->tax,
            'total' => (float) $payment->total,
        ]);
    }

    /**
     * Store a new payment (Checkout/Cobro POS).
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'study_ids' => 'required|array|min:1',
            'study_ids.*' => 'exists:studies,id',
            // Formas de pago (PaymentMethod = fuente única de verdad).
            'payment_method' => ['required', \Illuminate\Validation\Rule::in(PaymentMethod::values())],
            // Tarjeta: últimos 4 dígitos + banco obligatorios.
            'card_last4' => 'required_if:payment_method,debito,credito|nullable|digits:4',
            'card_bank' => 'required_if:payment_method,debito,credito|nullable|string|max:100',
            // Referencia/SPEI (transferencia) o número de cheque.
            'reference' => 'nullable|string|max:100',
            'discount_type' => 'required|in:pesos,percentage',
            'discount_amount' => 'required|numeric|min:0',
            'billing_folio' => 'nullable|string|max:255',
            'notes' => 'nullable|string',
        ], [
            'card_last4.required_if' => 'Captura los últimos 4 dígitos de la tarjeta.',
            'card_bank.required_if' => 'Selecciona el banco de la tarjeta.',
        ]);

        $user = Auth::user();
        $studyIds = $validated['study_ids'];

        DB::beginTransaction();

        try {
            // 1. Verify studies are not already paid
            $studies = Study::whereIn('id', $studyIds)->with('costs')->get();
            foreach ($studies as $study) {
                if ($study->isPaid()) {
                    throw new \Exception("El estudio ID #{$study->id} ya cuenta con un pago registrado.");
                }
            }

            // 2. Strict Server-Side Pricing Recalculation
            $subtotal = 0.0;
            $costsByStudyAndType = [];

            foreach ($studies as $study) {
                foreach ($study->costs as $cost) {
                    $subtotal += (float) $cost->price;
                    $costsByStudyAndType[] = [
                        'study_type_id' => $cost->study_type_id,
                        'price' => (float) $cost->price,
                    ];
                }
            }

            if ($subtotal <= 0) {
                throw new \Exception("El subtotal calculado para los estudios seleccionados es de $0.00. No se puede cobrar.");
            }

            // Calculate discount amount in pesos (un-disclaiming percentages)
            $discountInput = (float) $validated['discount_amount'];
            $discountAmountReal = 0.0;

            if ($validated['discount_type'] === 'percentage') {
                $discountAmountReal = $subtotal * ($discountInput / 100.0);
            } else {
                $discountAmountReal = $discountInput;
            }

            // Clamp discount to avoid negative totals
            if ($discountAmountReal > $subtotal) {
                $discountAmountReal = $subtotal;
            }

            // Net amount without IVA
            $netSubtotal = $subtotal - $discountAmountReal;

            // Recalculate 16% IVA tax and total strictly server side
            $tax = $netSubtotal * 0.16;
            $total = $netSubtotal * 1.16;

            // 3. Resolve Branch
            // Prioritize receptor branch, or fallback to first study's branch
            $branchId = $user->branch_id ?? $studies->first()->branch_id;

            // 4. Create Main Payment Record (with tax / c/IVA)
            // El folio de nota de venta se asigna aquí mismo, dentro de la
            // transacción del cobro: si el cobro se revierte, el folio también.
            $payment = Payment::create([
                'branch_id' => $branchId,
                'collected_by' => $user->id,
                'payment_method' => $validated['payment_method'],
                'card_last4' => $validated['card_last4'] ?? null,
                'card_bank' => $validated['card_bank'] ?? null,
                'reference' => $validated['reference'] ?? null,
                'subtotal' => $subtotal,
                'tax' => $tax,
                'discount_amount' => $discountAmountReal,
                'discount_type' => $validated['discount_type'],
                'total' => $total,
                'receipt_folio' => app(ReceiptFolioService::class)->next(),
                'billing_folio' => $validated['billing_folio'] ?? null,
                'notes' => $validated['notes'] ?? null,
            ]);

            // 5. Link Studies to Payment (payment_study pivot)
            $payment->studies()->attach($studyIds);

            // 6. Record Category payments s/IVA applying proportional discount
            // Formula: category_amount = base_price * (1 - total_discount / total_subtotal)
            // This guarantees Sum(payment_categories.amount) = subtotal - discount_amount_real
            // And Sum(payment_categories.amount) * 1.16 = total. Absolute perfection.
            $discountFactor = $subtotal > 0 ? (($subtotal - $discountAmountReal) / $subtotal) : 1.0;

            foreach ($costsByStudyAndType as $item) {
                $discountedAmountS_IVA = $item['price'] * $discountFactor;

                PaymentCategory::create([
                    'payment_id' => $payment->id,
                    'study_type_id' => $item['study_type_id'],
                    'amount' => $discountedAmountS_IVA,
                ]);
            }

            // 7. Register Cash Drawer Entry (IncomeEntry)
            IncomeEntry::create([
                'payment_id' => $payment->id,
                'branch_id' => $branchId,
                'user_id' => $user->id,
                'amount' => $total,
                'concept' => "Cobro POS - Estudios #" . implode(', #', $studyIds),
                'type' => 3, // Study Payment category
                'entry_date' => Carbon::now(),
            ]);

            // NOTA (ciclo RIS, regla de producto): el PAGO NO mueve el estado clínico.
            // "Para entrega" solo lo pone la aprobación de la interpretación — el
            // estado de cobro vive en la columna Pago (derivada de payments).

            // 8. Log activity to Audit Trail
            AuditLog::create([
                'user_id' => $user->id,
                'action' => 'POS_CHECKOUT',
                'study_id' => $studies->first()->id, // Anchor to primary study
                'description' => "Cobro POS exitoso. Pago ID #{$payment->id} de $" . number_format($total, 2) . " para estudios: #" . implode(', #', $studyIds) . " con método: {$payment->payment_method}",
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'new_values' => [
                    'payment_id' => $payment->id,
                    'subtotal' => $subtotal,
                    'discount' => $discountAmountReal,
                    'tax' => $tax,
                    'total' => $total,
                ]
            ]);

            DB::commit();

            return redirect()->back()->with('success', "Pago registrado. Nota de venta folio #{$payment->receipt_folio}.");

        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->withErrors([
                'error' => 'Error al procesar el pago: ' . $e->getMessage()
            ]);
        }
    }
}
