<?php

namespace App\Http\Controllers;

use App\Models\Study;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Branch;
use App\Models\Material;
use App\Enums\StudyStatus;
use App\Enums\UserRole;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /** Tope de puntos (días) de la serie de ingresos que se manda a la gráfica. */
    private const MAX_SERIES_DAYS = 366;

    /** Fecha del filtro en AAAA-MM-DD; lo que no sea una fecha real cae al valor por defecto. */
    private static function filterDate(mixed $value, Carbon $default): string
    {
        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
            [$y, $m, $d] = array_map('intval', explode('-', $value));
            if ($y >= 1900 && $y <= 2200 && checkdate($m, $d, $y)) {
                return $value;
            }
        }

        return $default->toDateString();
    }

    /**
     * Display the analytics dashboard.
     */
    public function index(Request $request): Response
    {
        $user = Auth::user();

        // Admin check if showing KPIs is allowed or user has show_kpis attribute
        $showKpis = $user->role === UserRole::ADMIN || $user->show_kpis;

        // Filters
        $branchId = $request->input('branch_id');
        if ($user->role !== UserRole::ADMIN && $user->branch_id) {
            $branchId = $user->branch_id;
        }

        // Fechas del filtro: solo AAAA-MM-DD reales (revisión 2026-11-23). Llegaban tal cual a
        // CarbonPeriod: con `?start_date=0001-01-01&end_date=9999-12-31` cualquier sesión ponía al
        // servidor a recorrer millones de días hasta agotar la memoria, y un texto cualquiera daba 500.
        $startDate = self::filterDate($request->input('start_date'), Carbon::now()->startOfMonth());
        $endDate = self::filterDate($request->input('end_date'), Carbon::now()->endOfMonth());
        if ($endDate < $startDate) {
            $endDate = $startDate;
        }

        // Base queries
        $studiesQuery = Study::where('status', '!=', StudyStatus::CANCELADO);
        $paymentsQuery = Payment::query();
        
        if ($branchId) {
            $studiesQuery->where('branch_id', $branchId);
            $paymentsQuery->where('branch_id', $branchId);
        }

        if ($startDate) {
            $studiesQuery->whereDate('study_date', '>=', $startDate);
            $paymentsQuery->whereDate('created_at', '>=', $startDate);
        }
        if ($endDate) {
            $studiesQuery->whereDate('study_date', '<=', $endDate);
            $paymentsQuery->whereDate('created_at', '<=', $endDate);
        }

        // Calculations
        $estudiosRealizados = $studiesQuery->count();
        $ingresosCobrados = (float) $paymentsQuery->sum('total');

        // Pending payments & Discounts (database-only queries)
        $descuentosAplicadosQuery = DB::table('payments')
            ->join('payment_study', 'payments.id', '=', 'payment_study.payment_id')
            ->join('studies', 'payment_study.study_id', '=', 'studies.id')
            ->where('studies.status', '!=', StudyStatus::CANCELADO->value);

        if ($branchId) {
            $descuentosAplicadosQuery->where('studies.branch_id', $branchId);
        }
        if ($startDate) {
            $descuentosAplicadosQuery->whereDate('studies.study_date', '>=', $startDate);
        }
        if ($endDate) {
            $descuentosAplicadosQuery->whereDate('studies.study_date', '<=', $endDate);
        }
        $descuentosAplicados = (float) $descuentosAplicadosQuery->sum('payments.discount_amount');

        $pendientePorCobrar = (float) \App\Models\StudyCost::whereIn('study_id', function ($query) use ($startDate, $endDate, $branchId) {
            $query->select('id')
                ->from('studies')
                ->where('status', '!=', StudyStatus::CANCELADO->value);
            if ($branchId) {
                $query->where('branch_id', $branchId);
            }
            if ($startDate) {
                $query->whereDate('study_date', '>=', $startDate);
            }
            if ($endDate) {
                $query->whereDate('study_date', '<=', $endDate);
            }
            $query->whereNotExists(function ($q) {
                $q->select(DB::raw(1))
                  ->from('payment_study')
                  ->whereColumn('payment_study.study_id', 'studies.id');
            });
        })->sum('price');

        // Branch-wise stats. Revisión 2026-11-23: dos consultas agrupadas en lugar de dos por sucursal
        // (N+1), y solo con permiso de KPIs: la recaudación por sucursal ya no viaja al navegador de
        // quien no la ve. Un usuario con sucursal (no Admin) solo recibe la suya.
        $branches = Branch::all();
        $branchStats = [];
        if ($showKpis) {
            $studiesByBranch = Study::query()
                ->whereDate('study_date', '>=', $startDate)
                ->whereDate('study_date', '<=', $endDate)
                ->where('status', '!=', StudyStatus::CANCELADO->value)
                ->selectRaw('branch_id, COUNT(*) as aggregate')
                ->groupBy('branch_id')
                ->pluck('aggregate', 'branch_id');
            $collectionByBranch = Payment::query()
                ->whereDate('created_at', '>=', $startDate)
                ->whereDate('created_at', '<=', $endDate)
                ->selectRaw('branch_id, SUM(total) as aggregate')
                ->groupBy('branch_id')
                ->pluck('aggregate', 'branch_id');

            $ownBranchOnly = $user->role !== UserRole::ADMIN && $user->branch_id;
            foreach ($branches as $branch) {
                if ($ownBranchOnly && (int) $branch->id !== (int) $user->branch_id) {
                    continue;
                }
                $branchStats[] = [
                    'id' => $branch->id,
                    'name' => $branch->name,
                    'studies_count' => (int) ($studiesByBranch[$branch->id] ?? 0),
                    'collection' => (float) ($collectionByBranch[$branch->id] ?? 0),
                ];
            }
        }

        // Lab-area-wise stats (grouped study types)
        $labAreaStats = DB::table('studies')
            ->join('study_study_type', 'studies.id', '=', 'study_study_type.study_id')
            ->join('study_types', 'study_study_type.study_type_id', '=', 'study_types.id')
            ->join('lab_areas', 'study_types.lab_area_id', '=', 'lab_areas.id')
            ->where('studies.status', '!=', StudyStatus::CANCELADO->value)
            ->whereDate('studies.study_date', '>=', $startDate)
            ->whereDate('studies.study_date', '<=', $endDate);
            
        if ($branchId) {
            $labAreaStats->where('studies.branch_id', $branchId);
        }
        
        $labAreaStats = $labAreaStats
            ->select('lab_areas.name', DB::raw('COUNT(studies.id) as count'))
            ->groupBy('lab_areas.id', 'lab_areas.name')
            ->get();

        // Serie diaria de ingresos cobrados (para la gráfica de línea).
        // Reutiliza la fuente de pagos; rellena días sin cobro con 0 para una línea continua.
        // Solo con permiso de KPIs (sin él la serie no viaja) y con tope de días: la gráfica pinta un
        // punto por día y un rango de años no debe convertirse en un bucle sin fin.
        $ingresosSerie = [];
        if ($showKpis) {
            $ingresosPorDia = (clone $paymentsQuery)
                ->selectRaw('DATE(created_at) as dia, SUM(total) as monto')
                ->groupBy('dia')
                ->pluck('monto', 'dia');

            $serieFin = Carbon::parse($endDate);
            $serieInicio = Carbon::parse($startDate)->max($serieFin->copy()->subDays(self::MAX_SERIES_DAYS - 1));
            foreach (CarbonPeriod::create($serieInicio, $serieFin) as $day) {
                $key = $day->toDateString();
                $ingresosSerie[] = [
                    'date' => $key,
                    'total' => (float) ($ingresosPorDia[$key] ?? 0),
                ];
            }
        }

        // Actividad reciente. Revisión 2026-11-23: antes viajaba el modelo completo del paciente (CURP,
        // teléfono, correo, domicilio) a cualquier sesión, de cualquier sucursal. Ahora solo a quien
        // busca pacientes (Worklist o Agenda), con las columnas que pinta el tablero y, en estudios,
        // acotado a la sucursal como el resto del tablero.
        $canSeePatients = Gate::allows('buscar-pacientes');

        $recentPatients = $canSeePatients
            ? Patient::orderBy('created_at', 'desc')->limit(5)
                ->get(['id', 'first_name', 'paternal_last_name', 'maternal_last_name', 'gender', 'created_at'])
            : collect();

        // Recent Studies — se anexa el importe real derivado de study_costs (Study::totalPrice()).
        $recentStudies = $canSeePatients
            ? Study::with(['patient:id,first_name,paternal_last_name', 'costs'])
                ->where('status', '!=', StudyStatus::CANCELADO)
                ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
                ->orderBy('study_date', 'desc')
                ->limit(5)
                ->get(['id', 'patient_id', 'branch_id', 'status', 'study_date'])
                ->each(function ($study) {
                    $study->setAttribute('total', (float) $study->costs->sum('price'));
                    $study->unsetRelation('costs');
                })
            : collect();

        // Operational status counts for dashboard menu grid
        $citasHoy = Study::where('status', StudyStatus::AGENDADO)
            ->whereDate('study_date', Carbon::today())
            ->count();
        $worklistPendientes = Study::whereIn('status', [StudyStatus::EN_PROCESO, StudyStatus::EN_ESPERA])
            ->count();
        $interpretacionesPendientes = Study::whereIn('status', [StudyStatus::GENERADO, StudyStatus::EN_REVISION])
            ->count();
        $pacientesTotal = Patient::count();
        $materialesTotal = Material::count();

        return Inertia::render('Dashboard', [
            'showKpis' => $showKpis,
            // Sin permiso de KPIs no viajan montos (antes se mandaban y solo el Vue los ocultaba).
            'kpis' => $showKpis ? [
                'estudios_realizados' => $estudiosRealizados,
                'ingresos_cobrados' => $ingresosCobrados,
                'pendiente_por_cobrar' => $pendientePorCobrar,
                'descuentos_aplicados' => $descuentosAplicados,
            ] : null,
            'counters' => [
                'citas_hoy' => $citasHoy,
                'worklist_pendientes' => $worklistPendientes,
                'interpretaciones_pendientes' => $interpretacionesPendientes,
                'pacientes_total' => $pacientesTotal,
                'materiales_total' => $materialesTotal,
            ],
            'filters' => [
                'branch_id' => (int) $branchId ?: null,
                'start_date' => $startDate,
                'end_date' => $endDate,
            ],
            'branchStats' => $branchStats,
            'labAreaStats' => $showKpis ? $labAreaStats : [],
            'ingresosSerie' => $showKpis ? $ingresosSerie : [],
            'recentPatients' => $recentPatients,
            'recentStudies' => $recentStudies,
            // Fuente única de etiquetas de estado — evita mapas duplicados en Vue.
            'statuses' => collect(StudyStatus::cases())->map(fn ($s) => [
                'value' => $s->value,
                'label' => $s->label(),
            ]),
            'catalogs' => [
                'branches' => $branches,
            ]
        ]);
    }
}

