<?php

namespace App\Http\Controllers;

use App\Enums\StudyStatus;
use App\Models\AgendaBlock;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\FeeRule;
use App\Models\Patient;
use App\Models\Payer;
use App\Models\PriceList;
use App\Models\Study;
use App\Models\StudyCost;
use App\Models\StudyType;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AgendaController extends Controller
{
    /**
     * Display the agenda/calendar dashboard.
     */
    public function index(Request $request): Response
    {
        $patients = Patient::orderBy('created_at', 'desc')
            ->limit(50)
            ->get()
            ->map(function ($patient) {
                return [
                    'id' => $patient->id,
                    'first_name' => $patient->first_name,
                    'paternal_last_name' => $patient->paternal_last_name,
                    'maternal_last_name' => $patient->maternal_last_name,
                    'fullName' => $patient->fullName,
                    'full_name' => $patient->fullName,
                    'age' => $patient->age,
                    'birth_date' => $patient->birth_date?->toDateString(),
                    'phone_primary' => $patient->phone_primary,
                    'label' => "{$patient->fullName} (" . ($patient->phone_primary ?? 'Sin teléfono') . ")",
                ];
            });

        $studyTypes = StudyType::where('active', true)->with('labArea')->get();
        $branches = Branch::all();
        $doctors = Doctor::active()->get();
        // Dependencias: el precio de cada estudio depende de la dependencia elegida
        // (el modal de cita selecciona Dependencia).
        $payers = Payer::where('active', true)->orderBy('name')->get(['id', 'name']);

        // Sucursal activa: viene del selector GLOBAL del layout (?branch_id). Si no
        // se especifica, la del usuario. null = "Todas las sucursales".
        $selectedBranchId = $request->has('branch_id')
            ? ($request->integer('branch_id') ?: null)
            : (Auth::user()?->branch_id ?? null);

        return Inertia::render('Agenda', [
            'patients' => $patients,
            'studyTypes' => $studyTypes,
            'branches' => $branches,
            'doctors' => $doctors,
            'payers' => $payers,
            'selectedBranchId' => $selectedBranchId,
            'successMessage' => session('success'),
        ]);
    }

    /**
     * Get appointments/studies for the calendar grid as JSON.
     */
    public function events(Request $request)
    {
        $start = $request->input('start', Carbon::now()->startOfMonth()->toDateString());
        $end = $request->input('end', Carbon::now()->endOfMonth()->toDateString());

        $query = Study::with(['patient', 'branch', 'studyTypes.labArea']);

        if ($start) {
            $query->whereDate('study_date', '>=', $start);
        }
        if ($end) {
            $query->whereDate('study_date', '<=', $end);
        }

        $studies = $query->get();

        $events = $studies->map(function (Study $study) {
            $patientName = $study->patient ? $study->patient->fullName : 'Paciente Desconocido';
            $firstType = $study->studyTypes->first();
            $studyTypeNames = $study->studyTypes->pluck('name')->implode(', ');
            $labAreaCode = $firstType?->labArea?->code;
            $title = "{$patientName} - [{$studyTypeNames}]";

            // Fin programado real (inicio y fin); sin valor, 30 min.
            $startAt = $study->study_date;
            $endAt = $study->scheduled_end ?? (clone $startAt)->addMinutes(30);

            return [
                'id' => $study->id,
                'title' => $title,
                'start' => $startAt->toIso8601String(),
                'end' => $endAt->toIso8601String(),
                'extendedProps' => [
                    'patient' => $patientName,
                    'study' => $studyTypeNames,
                    'branch' => $study->branch?->name ?? 'N/A',
                    'branchId' => $study->branch_id,
                    'status' => $study->status->label(),
                    'labAreaCode' => $labAreaCode,
                ],
            ];
        });

        // Bloqueos ("reservado"): eventos de fondo no clicables.
        // El bloqueo aplica a toda la sucursal en el rango.
        $blocks = AgendaBlock::overlapping(Carbon::parse($start), Carbon::parse($end)->endOfDay())
            ->get()
            ->map(function (AgendaBlock $block) {
                return [
                    'id' => "block-{$block->id}",
                    'title' => $block->reason ?: 'Reservado',
                    'start' => $block->starts_at->toIso8601String(),
                    'end' => $block->ends_at->toIso8601String(),
                    'display' => 'background',
                    'extendedProps' => [
                        'isBlock' => true,
                        'blockId' => $block->id,
                        'branchId' => $block->branch_id,
                    ],
                ];
            });

        return response()->json($events->concat($blocks)->values());
    }

    /**
     * Crear un bloqueo de agenda (reservar rango sin paciente).
     */
    public function storeBlock(Request $request)
    {
        $validated = $request->validate([
            'branch_id' => 'required|exists:branches,id',
            'starts_at' => 'required|date',
            'ends_at' => 'required|date|after:starts_at',
            'reason' => 'nullable|string|max:255',
        ]);

        $block = AgendaBlock::create([...$validated, 'created_by' => Auth::id()]);

        AuditLog::create([
            'user_id' => Auth::id(),
            'action' => 'AGENDA_BLOCK_CREATE',
            'description' => 'Bloqueo de agenda #' . $block->id . ' (' . ($validated['reason'] ?? 'sin motivo') . ')',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return redirect()->back()->with('success', 'Horario reservado correctamente.');
    }

    /**
     * Eliminar un bloqueo de agenda.
     */
    public function destroyBlock(Request $request, int $id)
    {
        $block = AgendaBlock::findOrFail($id);
        $block->delete();

        AuditLog::create([
            'user_id' => Auth::id(),
            'action' => 'AGENDA_BLOCK_DELETE',
            'description' => "Bloqueo de agenda #{$id} eliminado",
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return redirect()->back()->with('success', 'Reserva eliminada.');
    }

    /**
     * Buscador de estudios para el modal de cita: escribir → filtrar con el precio
     * de la dependencia elegida (motor Scout → Meili/database).
     */
    public function searchStudyTypes(Request $request)
    {
        $q = trim((string) $request->input('q', ''));
        $payerId = $request->integer('payer_id') ?: null;

        if (strlen($q) < 2) {
            return response()->json([]);
        }

        $types = StudyType::search($q)
            ->query(fn ($query) => $query->where('active', true)->with('labArea:id,code'))
            ->take(10)
            ->get();

        // Precio por dependencia (un solo query para los resultados).
        $prices = $payerId
            ? PriceList::where('payer_id', $payerId)
                ->whereIn('study_type_id', $types->pluck('id'))
                ->pluck('price', 'study_type_id')
            : collect();

        return response()->json($types->map(fn (StudyType $t) => [
            'id' => $t->id,
            'name' => $t->name,
            'labAreaCode' => $t->labArea?->code,
            'price' => $prices->has($t->id) ? (float) $prices->get($t->id) : null,
        ]));
    }

    /**
     * Store a scheduled appointment.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'patient_id' => 'required|exists:patients,id',
            'branch_id' => 'required|exists:branches,id',
            'payer_id' => 'nullable|exists:payers,id',
            'study_date' => 'required|date',
            'scheduled_end' => 'nullable|date|after:study_date',
            'study_type_ids' => 'required|array|min:1',
            'study_type_ids.*' => 'exists:study_types,id',
            'doctor_id' => 'nullable|exists:doctors,id',
            'notes' => 'nullable|string',
        ]);

        $startAt = Carbon::parse($validated['study_date']);
        // Fin: el indicado o +30 min; duración mínima 15 min (regla del PDF).
        $endAt = isset($validated['scheduled_end'])
            ? Carbon::parse($validated['scheduled_end'])
            : (clone $startAt)->addMinutes(30);

        if ($startAt->diffInMinutes($endAt) < 15) {
            return redirect()->back()->withErrors([
                'scheduled_end' => 'La duración mínima de una cita es de 15 minutos.',
            ]);
        }

        DB::beginTransaction();

        try {
            // Dependencia elegida en el modal; fallback al comportamiento previo.
            $payerId = $validated['payer_id']
                ?? (Payer::where('name', 'like', '%Particular%')->first()
                    ?? Payer::where('active', true)->first()
                    ?? Payer::first())?->id
                ?? 1;

            $study = Study::create([
                'patient_id' => $validated['patient_id'],
                'branch_id' => $validated['branch_id'],
                'payer_id' => $payerId,
                'doctor_id' => $validated['doctor_id'],
                'study_date' => $startAt,
                'scheduled_end' => $endAt,
                'status' => StudyStatus::AGENDADO,
                'notes' => $validated['notes'] ?? null,
            ]);

            $study->studyTypes()->attach($validated['study_type_ids']);

            foreach ($validated['study_type_ids'] as $studyTypeId) {
                // Find price
                $priceEntry = PriceList::where('study_type_id', $studyTypeId)
                    ->where('payer_id', $payerId)
                    ->first();

                $price = $priceEntry ? (float) $priceEntry->price : 0.0;

                // Honorarios como datos (fee_rules), por especificidad:
                // study_type+payer → study_type → payer → global. Fuente única: FeeRule::resolveFor().
                $feeRule = FeeRule::resolveFor($studyTypeId, $payerId);

                $doctorFee = 0.0;
                $technicianFee = 0.0;
                $materialCost = 0.0;

                if ($feeRule) {
                    $feeVal = (float) $feeRule->value;
                    $calculatedFee = $feeRule->calculation_type === 'percentage' 
                        ? ($price * $feeVal / 100.0) 
                        : $feeVal;

                    if ($feeRule->applies_to === 'doctor') {
                        $doctorFee = $calculatedFee;
                    } else if ($feeRule->applies_to === 'technician') {
                        $technicianFee = $calculatedFee;
                    }

                    if ($feeRule->requires_material) {
                        $materialCost = 50.0;
                    }
                }

                StudyCost::create([
                    'study_id' => $study->id,
                    'study_type_id' => $studyTypeId,
                    'price' => $price,
                    'doctor_fee' => $doctorFee,
                    'technician_fee' => $technicianFee,
                    'material_cost' => $materialCost,
                ]);
            }

            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'STUDY_SCHEDULE',
                'patient_id' => $validated['patient_id'],
                'study_id' => $study->id,
                'description' => "Cita agendada para el " . Carbon::parse($validated['study_date'])->format('d-m-Y H:i'),
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            DB::commit();

            return redirect()->back()->with('success', 'Cita agendada correctamente.');

        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->withErrors(['error' => 'Error al agendar cita: ' . $e->getMessage()]);
        }
    }
}
