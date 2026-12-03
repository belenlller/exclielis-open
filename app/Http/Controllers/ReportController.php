<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Enums\StudyStatus;
use App\Enums\UserRole;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    /**
     * Tipos de reporte soportados por el motor.
     * El cliente envía la clave; el servidor decide qué calcular.
     */
    private const TYPES = ['directivo', 'area', 'productividad', 'sabana', 'corte'];

    /**
     * Renderiza la página de reportes con los datos ya calculados server-side.
     */
    public function index(Request $request): Response
    {
        [$tipo, $startDate, $endDate, $branchId] = $this->resolveFilters($request);

        $report = $this->buildReport($tipo, $startDate, $endDate, $branchId);

        return Inertia::render('Reports', [
            'tipo' => $tipo,
            'report' => $report,
            'branches' => Branch::orderBy('name')->get(['id', 'name']),
            'filters' => [
                'tipo' => $tipo,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'branch_id' => $branchId !== null ? (int) $branchId : null,
            ],
            // Bloquea el selector de sucursal para roles no-admin con sucursal fija.
            'branchLocked' => $this->branchIsLocked(),
        ]);
    }

    /**
     * Exporta el reporte vigente (mismos filtros) a CSV con descarga forzada.
     */
    public function export(Request $request): StreamedResponse
    {
        [$tipo, $startDate, $endDate, $branchId] = $this->resolveFilters($request);

        $report = $this->buildReport($tipo, $startDate, $endDate, $branchId);

        $filename = "reporte_{$tipo}_{$startDate}_{$endDate}.csv";

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
            'Pragma' => 'no-cache',
        ];

        $callback = function () use ($tipo, $report) {
            $file = fopen('php://output', 'w');

            // BOM para que Excel reconozca UTF-8 (acentos correctos).
            fwrite($file, "\xEF\xBB\xBF");

            foreach ($this->csvRows($tipo, $report) as $row) {
                fputcsv($file, $row);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Normaliza y autoriza los filtros de entrada.
     * Para roles no-admin con sucursal asignada se fuerza su sucursal
     * (mismo criterio que WorklistController / DashboardController).
     *
     * @return array{0:string,1:string,2:string,3:?int}
     */
    private function resolveFilters(Request $request): array
    {
        $tipo = (string) $request->input('tipo', 'directivo');
        if (! in_array($tipo, self::TYPES, true)) {
            $tipo = 'directivo';
        }

        $startDate = $request->input('start_date', Carbon::now()->startOfMonth()->toDateString());
        $endDate = $request->input('end_date', Carbon::now()->endOfMonth()->toDateString());

        $branchId = $request->input('branch_id');
        $branchId = ($branchId === null || $branchId === '') ? null : (int) $branchId;

        $user = Auth::user();
        if ($this->branchIsLocked()) {
            $branchId = $user->branch_id;
        }

        return [$tipo, (string) $startDate, (string) $endDate, $branchId];
    }

    private function branchIsLocked(): bool
    {
        $user = Auth::user();

        return $user->role !== UserRole::ADMIN && $user->branch_id !== null;
    }

    /**
     * Despacha el cálculo del reporte según el tipo.
     */
    private function buildReport(string $tipo, string $startDate, string $endDate, ?int $branchId): array
    {
        return match ($tipo) {
            'area' => $this->labAreaReport($startDate, $endDate, $branchId),
            'productividad' => $this->productivityReport($startDate, $endDate, $branchId),
            'sabana' => $this->sabanaReport($startDate, $endDate, $branchId),
            'corte' => $this->corteReport($startDate, $endDate, $branchId),
            default => $this->executiveReport($startDate, $endDate, $branchId),
        };
    }

    /**
     * REPORTE DIRECTIVO
     * - studyTypeCounts: conteo de estudios por tipo de estudio (servicio).
     * - payerSummary: por dependencia/convenio (payer): # pacientes y # estudios distintos,
     *   y total cobrado real derivado de `payments` (verdad del cobro, no flags).
     *
     * El conteo de estudios deriva de la tabla pivote study_study_type
     * (un estudio puede llevar varios tipos). El total cobrado se obtiene
     * uniendo payments → payment_study → studies para atribuir el cobro al payer.
     */
    private function executiveReport(string $startDate, string $endDate, ?int $branchId): array
    {
        // 1) Conteo de estudios por tipo de estudio.
        $studyTypeCounts = DB::table('study_study_type')
            ->join('studies', 'study_study_type.study_id', '=', 'studies.id')
            ->join('study_types', 'study_study_type.study_type_id', '=', 'study_types.id')
            ->where('studies.status', '!=', StudyStatus::CANCELADO->value)
            ->whereDate('studies.study_date', '>=', $startDate)
            ->whereDate('studies.study_date', '<=', $endDate)
            ->when($branchId, fn ($q) => $q->where('studies.branch_id', $branchId))
            ->groupBy('study_types.id', 'study_types.name')
            ->select(
                'study_types.name as study_type',
                DB::raw('COUNT(*) as studies_count')
            )
            ->orderByDesc('studies_count')
            ->get()
            ->map(fn ($r) => [
                'study_type' => $r->study_type,
                'studies_count' => (int) $r->studies_count,
            ])
            ->all();

        // 2) Pacientes y estudios distintos por dependencia/convenio (payer).
        $patientsAndStudies = DB::table('studies')
            ->join('payers', 'studies.payer_id', '=', 'payers.id')
            ->where('studies.status', '!=', StudyStatus::CANCELADO->value)
            ->whereDate('studies.study_date', '>=', $startDate)
            ->whereDate('studies.study_date', '<=', $endDate)
            ->when($branchId, fn ($q) => $q->where('studies.branch_id', $branchId))
            ->groupBy('payers.id', 'payers.name')
            ->select(
                'payers.id as payer_id',
                'payers.name as payer',
                DB::raw('COUNT(DISTINCT studies.patient_id) as patients_count'),
                DB::raw('COUNT(DISTINCT studies.id) as studies_count')
            )
            ->get()
            ->keyBy('payer_id');

        // 3) Total realmente cobrado por payer, derivado de payments.
        //    Se divide payments.total entre el número de estudios ligados a cada pago
        //    para no inflar el cobro cuando un pago cubre varios estudios (de payers distintos).
        $collectedByPayer = DB::table('payment_study')
            ->join('payments', 'payment_study.payment_id', '=', 'payments.id')
            ->join('studies', 'payment_study.study_id', '=', 'studies.id')
            ->joinSub(
                DB::table('payment_study')
                    ->select('payment_id', DB::raw('COUNT(*) as studies_in_payment'))
                    ->groupBy('payment_id'),
                'pc',
                'pc.payment_id',
                '=',
                'payments.id'
            )
            ->where('studies.status', '!=', StudyStatus::CANCELADO->value)
            ->whereDate('payments.created_at', '>=', $startDate)
            ->whereDate('payments.created_at', '<=', $endDate)
            ->when($branchId, fn ($q) => $q->where('studies.branch_id', $branchId))
            ->groupBy('studies.payer_id')
            ->select(
                'studies.payer_id',
                DB::raw('SUM(payments.total / pc.studies_in_payment) as total_collected')
            )
            ->pluck('total_collected', 'payer_id');

        $payerSummary = $patientsAndStudies->map(fn ($r) => [
            'payer' => $r->payer,
            'patients_count' => (int) $r->patients_count,
            'studies_count' => (int) $r->studies_count,
            'total_collected' => round((float) ($collectedByPayer[$r->payer_id] ?? 0), 2),
        ])->values()->all();

        return [
            'studyTypeCounts' => $studyTypeCounts,
            'payerSummary' => $payerSummary,
        ];
    }

    /**
     * REPORTE POR ÁREA DEL LABORATORIO
     * Por cada área: # estudios distintos y monto cobrado.
     * El monto deriva de payment_categories (amount s/IVA) × 1.16 = total c/IVA,
     * que es la verdad del cobro (no se inventan montos ni IVA).
     */
    private function labAreaReport(string $startDate, string $endDate, ?int $branchId): array
    {
        // Conteo de estudios distintos por área.
        $counts = DB::table('study_study_type')
            ->join('studies', 'study_study_type.study_id', '=', 'studies.id')
            ->join('study_types', 'study_study_type.study_type_id', '=', 'study_types.id')
            ->join('lab_areas', 'study_types.lab_area_id', '=', 'lab_areas.id')
            ->where('studies.status', '!=', StudyStatus::CANCELADO->value)
            ->whereDate('studies.study_date', '>=', $startDate)
            ->whereDate('studies.study_date', '<=', $endDate)
            ->when($branchId, fn ($q) => $q->where('studies.branch_id', $branchId))
            ->groupBy('lab_areas.id', 'lab_areas.name')
            ->select(
                'lab_areas.id as lab_area_id',
                'lab_areas.name as area',
                DB::raw('COUNT(DISTINCT studies.id) as studies_count')
            )
            ->get()
            ->keyBy('lab_area_id');

        // Monto cobrado por área: payment_categories.amount (s/IVA) → ×1.16 c/IVA.
        $amounts = DB::table('payment_categories')
            ->join('payments', 'payment_categories.payment_id', '=', 'payments.id')
            ->join('study_types', 'payment_categories.study_type_id', '=', 'study_types.id')
            ->join('lab_areas', 'study_types.lab_area_id', '=', 'lab_areas.id')
            ->whereDate('payments.created_at', '>=', $startDate)
            ->whereDate('payments.created_at', '<=', $endDate)
            ->when($branchId, fn ($q) => $q->where('payments.branch_id', $branchId))
            ->groupBy('lab_areas.id')
            ->select(
                'lab_areas.id as lab_area_id',
                DB::raw('SUM(payment_categories.amount) as amount_subtotal')
            )
            ->pluck('amount_subtotal', 'lab_area_id');

        $rows = $counts->map(function ($r) use ($amounts) {
            $subtotal = (float) ($amounts[$r->lab_area_id] ?? 0);

            return [
                'labArea' => $r->area,
                'studies_count' => (int) $r->studies_count,
                'amount' => round($subtotal * 1.16, 2), // c/IVA al 16%
            ];
        })->sortByDesc('studies_count')->values()->all();

        return ['rows' => $rows];
    }

    /**
     * REPORTE DE PRODUCTIVIDAD
     * # estudios atendidos por técnico y por radiólogo.
     * Deriva de studies.technician_id / studies.radiologist_id.
     */
    private function productivityReport(string $startDate, string $endDate, ?int $branchId): array
    {
        $byColumn = function (string $column) use ($startDate, $endDate, $branchId) {
            return DB::table('studies')
                ->join('users', "studies.{$column}", '=', 'users.id')
                ->whereNotNull("studies.{$column}")
                ->where('studies.status', '!=', StudyStatus::CANCELADO->value)
                ->whereDate('studies.study_date', '>=', $startDate)
                ->whereDate('studies.study_date', '<=', $endDate)
                ->when($branchId, fn ($q) => $q->where('studies.branch_id', $branchId))
                ->groupBy('users.id', 'users.name')
                ->select(
                    'users.name as name',
                    DB::raw('COUNT(studies.id) as studies_count')
                )
                ->orderByDesc('studies_count')
                ->get()
                ->map(fn ($r) => [
                    'name' => $r->name,
                    'studies_count' => (int) $r->studies_count,
                ])
                ->all();
        };

        return [
            'technicians' => $byColumn('technician_id'),
            'radiologists' => $byColumn('radiologist_id'),
        ];
    }

    /**
     * SÁBANA — reporte financiero línea por línea (modelo auditable, ver docs sabana-historial).
     *
     * - Universo: estudios NO cancelados en el rango (espejo de /main): pagados Y pendientes.
     * - Una línea por servicio asignado (pivote study_study_type, fuente de verdad de los servicios).
     * - Monto por estudio:
     *     · PAGADO  → monto real del comprobante (SUM payments.total, ya con descuento), prorrateado
     *       entre sus servicios en proporción al precio de catálogo. Cuadra con caja.
     *     · PENDIENTE → catálogo (study_costs.price s/IVA) como cuenta por cobrar.
     * - IVA = 16%; nunca se toman montos del cliente.
     */
    private function sabanaReport(string $startDate, string $endDate, ?int $branchId): array
    {
        $rows = DB::table('study_study_type')
            ->join('studies', 'study_study_type.study_id', '=', 'studies.id')
            ->join('study_types', 'study_study_type.study_type_id', '=', 'study_types.id')
            ->join('patients', 'studies.patient_id', '=', 'patients.id')
            ->join('branches', 'studies.branch_id', '=', 'branches.id')
            ->leftJoin('payers', 'studies.payer_id', '=', 'payers.id')
            ->leftJoin('study_costs', function ($j) {
                $j->on('study_costs.study_id', '=', 'study_study_type.study_id')
                  ->on('study_costs.study_type_id', '=', 'study_study_type.study_type_id');
            })
            ->where('studies.status', '!=', StudyStatus::CANCELADO->value)
            ->whereDate('studies.study_date', '>=', $startDate)
            ->whereDate('studies.study_date', '<=', $endDate)
            ->when($branchId, fn ($q) => $q->where('studies.branch_id', $branchId))
            ->select(
                'studies.id as study_id',
                'studies.study_date',
                'study_types.name as service',
                'branches.name as branch',
                'payers.name as payer',
                DB::raw("TRIM(CONCAT(patients.paternal_last_name, ' ', COALESCE(patients.maternal_last_name, ''), ', ', patients.first_name)) as patient"),
                DB::raw('COALESCE(study_costs.price, 0) as catalog_price') // s/IVA
            )
            ->orderByDesc('studies.study_date')
            ->orderByDesc('studies.id')
            ->get();

        if ($rows->isEmpty()) {
            return ['lines' => [], 'totals' => ['lines' => 0, 'studies' => 0, 'total' => 0, 'paid' => 0, 'pending' => 0]];
        }

        $studyIds = $rows->pluck('study_id')->unique()->values()->all();

        // Pagado real por estudio (c/IVA, con descuentos), prorrateado si un pago cubre varios estudios.
        $paidByStudy = DB::table('payment_study as ps')
            ->join('payments as p', 'ps.payment_id', '=', 'p.id')
            ->joinSub(
                DB::table('payment_study')->select('payment_id', DB::raw('COUNT(*) as n'))->groupBy('payment_id'),
                'cnt',
                'cnt.payment_id',
                '=',
                'p.id'
            )
            ->whereIn('ps.study_id', $studyIds)
            ->groupBy('ps.study_id')
            ->select('ps.study_id', DB::raw('SUM(p.total / cnt.n) as paid'))
            ->pluck('paid', 'study_id');

        // Suma de catálogo y nº de líneas por estudio (para el reparto proporcional).
        $catalogSum = [];
        $lineCount = [];
        foreach ($rows as $r) {
            $catalogSum[$r->study_id] = ($catalogSum[$r->study_id] ?? 0) + (float) $r->catalog_price;
            $lineCount[$r->study_id] = ($lineCount[$r->study_id] ?? 0) + 1;
        }

        $distributed = [];
        $seenLine = [];
        $lines = [];
        $totalCIva = 0.0;
        $totalPagado = 0.0;
        $totalPendiente = 0.0;

        foreach ($rows as $r) {
            $sid = $r->study_id;
            $catalogPrice = (float) $r->catalog_price;
            $seenLine[$sid] = ($seenLine[$sid] ?? 0) + 1;
            $isLast = $seenLine[$sid] === $lineCount[$sid];
            $isPaid = isset($paidByStudy[$sid]) && (float) $paidByStudy[$sid] > 0;

            if ($isPaid) {
                $target = round((float) $paidByStudy[$sid], 2);
                $cIva = $catalogSum[$sid] > 0
                    ? round($target * ($catalogPrice / $catalogSum[$sid]), 2)
                    : round($target / $lineCount[$sid], 2);
                $distributed[$sid] = ($distributed[$sid] ?? 0) + $cIva;
                if ($isLast) {
                    // Ajuste de redondeo en la última línea para cuadrar exacto con el comprobante.
                    $cIva = round($cIva + ($target - $distributed[$sid]), 2);
                }
                $status = 'Pagado';
                $mark = '';
                $totalPagado += $cIva;
            } else {
                $cIva = round($catalogPrice * 1.16, 2);
                $status = 'Pendiente';
                $mark = $catalogPrice <= 0 ? 'SIN PRECIO EN CATÁLOGO' : '';
                $totalPendiente += $cIva;
            }

            $sIva = round($cIva / 1.16, 2);
            $iva = round($cIva - $sIva, 2);
            $totalCIva += $cIva;

            $lines[] = [
                'study_id' => (int) $sid,
                'date' => Carbon::parse($r->study_date)->toDateString(),
                'patient' => $r->patient,
                'service' => $r->service,
                'branch' => $r->branch,
                'payer' => $r->payer ?? '—',
                'price_subtotal' => $sIva,
                'iva' => $iva,
                'price_total' => $cIva,
                'status' => $status,
                'mark' => $mark,
            ];
        }

        return [
            'lines' => $lines,
            'totals' => [
                'lines' => count($lines),
                'studies' => count($studyIds),
                'total' => round($totalCIva, 2),
                'paid' => round($totalPagado, 2),
                'pending' => round($totalPendiente, 2),
            ],
        ];
    }

    /**
     * CORTE DE CAJA — lo cobrado en el periodo, para cuadrar el cajón.
     * Deriva de `payments` (verdad del cobro). Desglose por cajero y por forma de pago.
     */
    private function corteReport(string $startDate, string $endDate, ?int $branchId): array
    {
        $base = fn () => DB::table('payments')
            ->whereDate('payments.created_at', '>=', $startDate)
            ->whereDate('payments.created_at', '<=', $endDate)
            ->when($branchId, fn ($q) => $q->where('payments.branch_id', $branchId));

        $byCashier = $base()
            ->join('users', 'payments.collected_by', '=', 'users.id')
            ->groupBy('users.id', 'users.name')
            ->select('users.name as cashier', DB::raw('COUNT(*) as count'), DB::raw('SUM(payments.total) as total'))
            ->orderByDesc('total')
            ->get()
            ->map(fn ($r) => ['cashier' => $r->cashier, 'count' => (int) $r->count, 'total' => round((float) $r->total, 2)])
            ->all();

        // Etiquetas desde App\Enums\PaymentMethod (fuente única; 7 métodos).
        $byMethod = $base()
            ->groupBy('payments.payment_method')
            ->select('payments.payment_method as method', DB::raw('COUNT(*) as count'), DB::raw('SUM(payments.total) as total'))
            ->orderByDesc('total')
            ->get()
            ->map(fn ($r) => ['method' => \App\Enums\PaymentMethod::labelFor($r->method), 'count' => (int) $r->count, 'total' => round((float) $r->total, 2)])
            ->all();

        $grand = $base()->selectRaw('COUNT(*) as count, COALESCE(SUM(payments.total), 0) as total')->first();

        return [
            'byCashier' => $byCashier,
            'byMethod' => $byMethod,
            'totals' => ['count' => (int) $grand->count, 'total' => round((float) $grand->total, 2)],
        ];
    }

    /**
     * Aplana el reporte a filas CSV (encabezados + datos) según el tipo.
     *
     * @return iterable<array<int,string|int|float>>
     */
    private function csvRows(string $tipo, array $report): iterable
    {
        if ($tipo === 'sabana') {
            yield ['ID Estudio', 'Fecha', 'Paciente', 'Servicio', 'Sucursal', 'Dependencia', 'Precio s/IVA', 'IVA', 'Precio c/IVA', 'Estatus', 'Marca'];
            foreach ($report['lines'] as $l) {
                yield [
                    $l['study_id'], $l['date'], $l['patient'], $l['service'], $l['branch'], $l['payer'],
                    number_format($l['price_subtotal'], 2, '.', ''),
                    number_format($l['iva'], 2, '.', ''),
                    number_format($l['price_total'], 2, '.', ''),
                    $l['status'], $l['mark'],
                ];
            }
            $t = $report['totals'];
            yield [];
            yield ['', '', '', '', '', 'TOTAL c/IVA', '', '', number_format($t['total'], 2, '.', ''), '', ''];
            yield ['', '', '', '', '', 'Pagado', '', '', number_format($t['paid'], 2, '.', ''), '', ''];
            yield ['', '', '', '', '', 'Pendiente', '', '', number_format($t['pending'], 2, '.', ''), '', ''];

            return;
        }

        if ($tipo === 'corte') {
            yield ['Cajero', 'Cobros', 'Total'];
            foreach ($report['byCashier'] as $r) {
                yield [$r['cashier'], $r['count'], number_format($r['total'], 2, '.', '')];
            }
            yield [];
            yield ['Forma de pago', 'Cobros', 'Total'];
            foreach ($report['byMethod'] as $r) {
                yield [$r['method'], $r['count'], number_format($r['total'], 2, '.', '')];
            }
            yield [];
            yield ['TOTAL', $report['totals']['count'], number_format($report['totals']['total'], 2, '.', '')];

            return;
        }

        if ($tipo === 'area') {
            yield ['Área', 'Estudios', 'Monto cobrado (c/IVA)'];
            foreach ($report['rows'] as $r) {
                yield [$r['labArea'], $r['studies_count'], number_format($r['amount'], 2, '.', '')];
            }

            return;
        }

        if ($tipo === 'productividad') {
            yield ['Técnico', 'Estudios atendidos'];
            foreach ($report['technicians'] as $r) {
                yield [$r['name'], $r['studies_count']];
            }
            yield [];
            yield ['Radiólogo', 'Estudios atendidos'];
            foreach ($report['radiologists'] as $r) {
                yield [$r['name'], $r['studies_count']];
            }

            return;
        }

        // Directivo
        yield ['Tipo de estudio', 'Estudios'];
        foreach ($report['studyTypeCounts'] as $r) {
            yield [$r['study_type'], $r['studies_count']];
        }
        yield [];
        yield ['Dependencia / Convenio', 'Pacientes', 'Estudios', 'Total cobrado'];
        foreach ($report['payerSummary'] as $r) {
            yield [
                $r['payer'],
                $r['patients_count'],
                $r['studies_count'],
                number_format($r['total_collected'], 2, '.', ''),
            ];
        }
    }
}
