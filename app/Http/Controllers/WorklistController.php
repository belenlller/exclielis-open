<?php

namespace App\Http\Controllers;

use App\Enums\StudyStatus;
use App\Enums\UserRole;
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
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class WorklistController extends Controller
{
    /**
     * Display the main worklist dashboard.
     */
    public function index(Request $request): Response
    {
        $user = Auth::user();

        // 1. Get Filters
        $branchId = $request->input('branch_id');
        // Standardize: if user is not admin and has a branch, enforce their branch
        if ($user->role !== \App\Enums\UserRole::ADMIN && $user->branch_id) {
            $branchId = $user->branch_id;
        }

        $startDate = $request->input('start_date', Carbon::today()->toDateString());
        $endDate = $request->input('end_date', Carbon::today()->toDateString());
        $status = $request->input('status');
        $search = $request->input('search');

        // Búsqueda desacoplada de la fecha: si el usuario busca por nombre y NO fijó
        // fechas, se busca en todo el histórico (antes "Judy" devolvía vacío por el
        // default a hoy). Sin búsqueda, sí se aplica el rango (operación diaria).
        $hasExplicitDates = $request->filled('start_date') || $request->filled('end_date');
        $applyDateFilter = ! $search || $hasExplicitDates;

        // 2. Query Studies
        $studiesQuery = Study::with([
            'patient',
            'branch',
            'payer',
            'doctor',
            'technician:id,name',
            'radiologist:id,name',
            'studyTypes',
            'costs.studyType',
            'payments'
        ]);

        if ($branchId) {
            $studiesQuery->where('branch_id', $branchId);
        }

        if ($applyDateFilter && $startDate) {
            $studiesQuery->whereDate('study_date', '>=', $startDate);
        }
        if ($applyDateFilter && $endDate) {
            $studiesQuery->whereDate('study_date', '<=', $endDate);
        }

        if ($status) {
            $studiesQuery->where('status', $status);
        }

        if ($search) {
            $studiesQuery->where(function ($q) use ($search) {
                $q->whereHas('patient', function ($pq) use ($search) {
                    $pq->where('first_name', 'like', "%{$search}%")
                        ->orWhere('paternal_last_name', 'like', "%{$search}%")
                        ->orWhere('maternal_last_name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                })->orWhere('notes', 'like', "%{$search}%")
                  ->orWhere('placeholder_reason', 'like', "%{$search}%");
            });
        }

        // Fetch paginated or complete results (let's get latest first)
        $studies = $studiesQuery->orderBy('study_date', 'desc')->get();

        // 3. Calculate Server-Side KPIs (Today's statistics)
        $todayStart = Carbon::today();
        $todayEnd = Carbon::today()->endOfDay();

        $todayQuery = Study::whereBetween('study_date', [$todayStart, $todayEnd]);
        if ($branchId) {
            $todayQuery->where('branch_id', $branchId);
        }

        $todayStudies = $todayQuery->get();
        $todayCount = $todayStudies->count();

        // Cash collection today (from payments registered today)
        $todayPaymentsQuery = \App\Models\Payment::whereBetween('created_at', [$todayStart, $todayEnd]);
        if ($branchId) {
            $todayPaymentsQuery->where('branch_id', $branchId);
        }
        $todayCollection = (float) $todayPaymentsQuery->sum('total');

        // Unpaid counts and totals
        $pendingPaymentsCount = 0;
        $pendingPaymentsTotal = 0.0;

        foreach ($studies as $std) {
            if (!$std->isPaid()) {
                $pendingPaymentsCount++;
                $pendingPaymentsTotal += $std->totalPrice();
            }
        }

        // 4. Retrieve Catalog data for drawer and filters
        $branches = Branch::all();
        $payers = Payer::where('active', true)->get();
        $studyTypes = StudyType::where('active', true)->with('labArea')->get();
        $doctors = Doctor::active()->get();

        // 5. Build StudyTypes with custom payer pricing mapped directly
        // This helps the frontend easily show the matching cost when changing payer and study type.
        $pricingMatrix = PriceList::all()->groupBy('study_type_id')->map(function ($group) {
            return $group->keyBy('payer_id')->map(fn ($item) => (float) $item->price);
        });

        return Inertia::render('Worklist', [
            'studies' => $studies,
            'filters' => [
                'branch_id' => $branchId,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'status' => $status,
                'search' => $search,
            ],
            'kpis' => [
                'today_count' => $todayCount,
                'today_collection' => $todayCollection,
                'pending_count' => $pendingPaymentsCount,
                'pending_total' => $pendingPaymentsTotal,
            ],
            'catalogs' => [
                'branches' => $branches,
                'payers' => $payers,
                'studyTypes' => $studyTypes,
                'doctors' => $doctors,
                // Asignación de recepción (técnico y médico que interpreta)
                'technicians' => User::where('role', UserRole::TECNICO)->where('active', true)->get(['id', 'name']),
                'radiologists' => User::where('role', UserRole::MEDICO)->where('active', true)->get(['id', 'name']),
                'pricingMatrix' => $pricingMatrix,
                'statuses' => collect(StudyStatus::cases())->map(fn ($s) => [
                    'value' => $s->value,
                    'label' => $s->label(),
                ]),
                // Formas de pago (PaymentMethod) + bancos (catálogo) para el POS.
                'paymentMethods' => \App\Enums\PaymentMethod::options(),
                'banks' => [
                    'BANORTE', 'BBVA BANCOMER', 'BANAMEX', 'SANTANDER', 'HSBC', 'SCOTIABANK',
                    'BANBAJÍO', 'INBURSA', 'BANREGIO', 'BANCO AZTECA', 'BANCOPPEL', 'OTRO',
                ],
            ],
        ]);
    }

    /**
     * Autocomplete patients search.
     */
    public function autocompletePatients(Request $request)
    {
        $search = $request->input('q');
        if (strlen($search) < 2) {
            return response()->json([]);
        }

        // Búsqueda vía Scout (Meilisearch o database engine según SCOUT_DRIVER);
        // withCount añade la cantidad de estudios.
        $patients = Patient::search($search)
            ->query(fn ($q) => $q->withCount('studies'))
            ->take(10)
            ->get()
            ->map(function ($patient) {
                return [
                    'id' => $patient->id,
                    'first_name' => $patient->first_name,
                    'paternal_last_name' => $patient->paternal_last_name,
                    'maternal_last_name' => $patient->maternal_last_name,
                    'full_name' => $patient->fullName,
                    'gender' => $patient->gender,
                    'birth_date' => $patient->birth_date ? $patient->birth_date->toDateString() : null,
                    'age' => $patient->age,
                    'studies_count' => $patient->studies_count,
                    'email' => $patient->email,
                    'phone_primary' => $patient->phone_primary,
                    'phone_secondary' => $patient->phone_secondary,
                    'address' => $patient->address,
                    'state' => $patient->state,
                    'municipality' => $patient->municipality,
                    'civil_status' => $patient->civil_status,
                    'occupation' => $patient->occupation,
                    // Etiqueta enriquecida: nombre · edad · nacimiento · # estudios
                    'label' => "{$patient->fullName} · {$patient->age} años · "
                        . ($patient->birth_date ? $patient->birth_date->format('d/m/Y') : 's/f')
                        . " · {$patient->studies_count} estudios",
                ];
            });

        return response()->json($patients);
    }

    /**
     * Autocomplete doctors search.
     */
    public function autocompleteDoctors(Request $request)
    {
        $search = $request->input('q');
        if (strlen($search) < 2) {
            return response()->json([]);
        }

        $doctors = Doctor::active()
            ->where('name', 'like', "%{$search}%")
            ->orWhere('specialty', 'like', "%{$search}%")
            ->limit(10)
            ->get()
            ->map(function ($doc) {
                return [
                    'id' => $doc->id,
                    'name' => $doc->name,
                    'label' => "{$doc->name} ({$doc->specialty})",
                ];
            });

        return response()->json($doctors);
    }

    /**
     * Create a new Study and Patient if necessary.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            // Patient details
            'patient_id' => 'nullable|exists:patients,id',
            'first_name' => 'required_without:patient_id|nullable|string|max:255',
            'paternal_last_name' => 'required_without:patient_id|nullable|string|max:255',
            'maternal_last_name' => 'nullable|string|max:255',
            'gender' => 'required_without:patient_id|nullable|string|in:M,F',
            'birth_date' => 'required_without:patient_id|nullable|date',
            'phone_primary' => 'required_without:patient_id|nullable|string',
            'phone_secondary' => 'nullable|string',
            'email' => 'nullable|email|max:255',
            'address' => 'nullable|string',
            'state' => 'nullable|string',
            'municipality' => 'nullable|string',
            'civil_status' => 'nullable|string',
            'occupation' => 'nullable|string',

            // Study details
            'branch_id' => 'required|exists:branches,id',
            'payer_id' => 'required|exists:payers,id',
            'doctor_id' => 'nullable|exists:doctors,id',
            'doctor_name' => 'nullable|string|max:255', // If doctor is not in db, auto-create
            'study_type_ids' => 'required|array|min:1',
            'study_type_ids.*' => 'exists:study_types,id',
            'placeholder_reason' => 'nullable|string|max:255',
            'notes' => 'nullable|string',
        ]);

        DB::beginTransaction();

        try {
            // 1. Resolve or Create Patient
            if ($validated['patient_id']) {
                $patient = Patient::findOrFail($validated['patient_id']);
            } else {
                $patient = Patient::create([
                    'first_name' => $validated['first_name'],
                    'paternal_last_name' => $validated['paternal_last_name'],
                    'maternal_last_name' => $validated['maternal_last_name'] ?? null,
                    'gender' => $validated['gender'],
                    'birth_date' => $validated['birth_date'],
                    'phone_primary' => $validated['phone_primary'],
                    'phone_secondary' => $validated['phone_secondary'] ?? null,
                    'email' => $validated['email'] ?? null,
                    'address' => $validated['address'] ?? null,
                    'state' => $validated['state'] ?? null,
                    'municipality' => $validated['municipality'] ?? null,
                    'civil_status' => $validated['civil_status'] ?? null,
                    'occupation' => $validated['occupation'] ?? null,
                ]);

                AuditLog::create([
                    'user_id' => Auth::id(),
                    'action' => 'PATIENT_CREATE',
                    'patient_id' => $patient->id,
                    'description' => "Paciente creado: {$patient->fullName}",
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                ]);
            }

            // 2. Resolve Doctor (or create if doctor_name is provided)
            $doctorId = $validated['doctor_id'];
            if (!$doctorId && !empty($validated['doctor_name'])) {
                $doctor = Doctor::create([
                    'name' => $validated['doctor_name'],
                    'specialty' => 'General / Desconocido',
                    'active' => true,
                ]);
                $doctorId = $doctor->id;

                AuditLog::create([
                    'user_id' => Auth::id(),
                    'action' => 'DOCTOR_CREATE',
                    'description' => "Doctor auto-creado desde registro de estudio: {$doctor->name}",
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                ]);
            }

            // 3. Create Study
            $study = Study::create([
                'patient_id' => $patient->id,
                'branch_id' => $validated['branch_id'],
                'payer_id' => $validated['payer_id'],
                'doctor_id' => $doctorId,
                'study_date' => Carbon::now(),
                'status' => StudyStatus::EN_PROCESO,
                'placeholder_reason' => $validated['placeholder_reason'] ?? null,
                'notes' => $validated['notes'] ?? null,
            ]);

            // 4. Attach study types and calculate costs server-side
            $study->studyTypes()->attach($validated['study_type_ids']);
            $this->buildStudyCosts($study, $validated['study_type_ids'], (int) $validated['payer_id']);

            // Create Audit Log
            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'STUDY_CREATE',
                'patient_id' => $patient->id,
                'study_id' => $study->id,
                'description' => "Estudio registrado exitosamente. Folio/ID: {$study->id} para paciente: {$patient->fullName}",
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            DB::commit();

            return redirect()->back()->with('success', 'Estudio registrado correctamente.');

        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->withErrors([
                'error' => 'Error al registrar estudio: ' . $e->getMessage()
            ]);
        }
    }

    /**
     * GUARDAR de recepción.
     * Verifica/asigna datos del estudio y marca al paciente "en el edificio":
     * AGENDADO (8) → EN_PROCESO (1). No pone 1 a ciegas:
     * no regresa estudios que ya avanzaron en el ciclo (9/10/3/4).
     */
    public function update(Request $request, int $id)
    {
        $study = Study::with('studyTypes')->findOrFail($id);

        $validated = $request->validate([
            'patient_id' => 'required|exists:patients,id',
            'payer_id' => 'required|exists:payers,id',
            'doctor_id' => 'nullable|exists:doctors,id',
            'technician_id' => 'nullable|exists:users,id',
            'radiologist_id' => 'nullable|exists:users,id',
            'study_date' => 'required|date',
            'study_type_ids' => 'required|array|min:1',
            'study_type_ids.*' => 'exists:study_types,id',
            'notes' => 'nullable|string',
        ]);

        // Orden cuyos resultados el portal ya entrega (revisión 2026-11-23): ya no cambia de paciente ni
        // de estudios. Este guardado los pasaba a otro paciente (que los veía en su portal) o quitaba el
        // estudio con sus analitos de la hoja, sin versión nueva ni motivo. Lo demás del renglón sí se
        // puede editar.
        if ($this->resultsReachedPatient($study)) {
            $sameTypes = collect($validated['study_type_ids'])->map(fn ($v) => (int) $v)->sort()->values()->all()
                === $study->studyTypes->pluck('id')->map(fn ($v) => (int) $v)->sort()->values()->all();
            if ((int) $validated['patient_id'] !== (int) $study->patient_id || ! $sameTypes) {
                return redirect()->back()->withErrors([
                    'error' => 'La orden ya tiene resultados que el paciente puede consultar: no se puede cambiar de paciente ni de estudios.',
                ]);
            }
        }

        DB::beginTransaction();

        try {
            $statusBefore = $study->status;

            $study->update([
                'patient_id' => $validated['patient_id'],
                'payer_id' => $validated['payer_id'],
                'doctor_id' => $validated['doctor_id'],
                'technician_id' => $validated['technician_id'],
                'radiologist_id' => $validated['radiologist_id'],
                'study_date' => Carbon::parse($validated['study_date']),
                'notes' => $validated['notes'] ?? null,
            ]);

            // Sincronizar estudios solicitados + recalcular costos server-side si cambió algo.
            $newTypeIds = collect($validated['study_type_ids'])->map(fn ($v) => (int) $v)->sort()->values();
            $currentTypeIds = $study->studyTypes->pluck('id')->sort()->values();
            $payerChanged = (int) $study->getOriginal('payer_id') !== (int) $validated['payer_id'];

            if ($newTypeIds->all() !== $currentTypeIds->all() || $payerChanged) {
                $study->studyTypes()->sync($newTypeIds);
                $study->costs()->delete();
                $this->buildStudyCosts($study, $newTypeIds->all(), (int) $validated['payer_id']);
            }

            // Transición del ciclo RIS: el GUARDAR de recepción = paciente en el edificio.
            if ($statusBefore === StudyStatus::AGENDADO) {
                $study->update(['status' => StudyStatus::EN_PROCESO]);
            }

            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'STUDY_RECEPTION_SAVE',
                'patient_id' => $study->patient_id,
                'study_id' => $study->id,
                'description' => $statusBefore === StudyStatus::AGENDADO
                    ? "Recepción confirmó llegada del paciente (Agendado → En proceso), estudio #{$study->id}"
                    : "Recepción actualizó datos del estudio #{$study->id}",
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            DB::commit();

            return redirect()->back()->with('success', $statusBefore === StudyStatus::AGENDADO
                ? 'Paciente recibido: el estudio pasó a "En proceso".'
                : 'Estudio actualizado correctamente.');
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->withErrors(['error' => 'Error al guardar: ' . $e->getMessage()]);
        }
    }

    /**
     * Entrega de resultados:
     * PARA_ENTREGA (3) → ENTREGADO (4) capturando a quién se entrega.
     */
    public function deliver(Request $request, int $id)
    {
        $validated = $request->validate([
            'delivered_to' => 'required|string|max:255',
        ]);

        $study = Study::findOrFail($id);

        if ($study->status !== StudyStatus::PARA_ENTREGA) {
            return redirect()->back()->withErrors([
                'error' => 'Solo se pueden entregar estudios en estado "Para entrega".',
            ]);
        }

        $study->update([
            'status' => StudyStatus::ENTREGADO,
            'delivered_to' => $validated['delivered_to'],
            'delivered_at' => Carbon::now(),
        ]);

        AuditLog::create([
            'user_id' => Auth::id(),
            'action' => 'STUDY_DELIVER',
            'patient_id' => $study->patient_id,
            'study_id' => $study->id,
            'description' => "Resultados del estudio #{$study->id} entregados a: {$validated['delivered_to']}",
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return redirect()->back()->with('success', 'Entrega registrada correctamente.');
    }

    /**
     * ¿El portal del paciente ya entrega algo de esta orden? Son las dos reglas con las que entrega hoy
     * ResultPortalController, sin decidir otra: la hoja de analitos en un estado entregable y el
     * informe aprobado y vigente (este último sin importar el estado del estudio).
     */
    private function resultsReachedPatient(Study $study): bool
    {
        return in_array($study->status, ResultPortalController::PATIENT_DELIVERABLE_STATUSES, true)
            || $study->interpretations()
                ->where('status', StudyStatus::APROBADO)
                ->where('is_current', true)
                ->exists();
    }

    /**
     * Costos por estudio (precio por dependencia + honorarios por reglas de datos).
     * Server-side SIEMPRE; usado por store() y update().
     */
    private function buildStudyCosts(Study $study, array $studyTypeIds, int $payerId): void
    {
        foreach ($studyTypeIds as $studyTypeId) {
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
                } elseif ($feeRule->applies_to === 'technician') {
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
    }
}
