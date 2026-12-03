<?php

namespace App\Http\Controllers;

use App\Models\Study;
use App\Models\StudyType;
use App\Models\Interpretation;
use App\Models\Material;
use App\Models\MaterialStock;
use App\Models\AuditLog;
use App\Models\ResultToken;
use App\Enums\StudyStatus;
use App\Enums\UserRole;
use App\Mail\InterpretationResultMail;
use App\Services\InterpretationPdfService;
use App\Support\PublicUrl;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Inertia\Inertia;
use Inertia\Response;

class InterpretationController extends Controller
{
    /**
     * Display a list of studies for interpretations.
     */
    public function index(Request $request): Response
    {
        $user = Auth::user();

        // Filters
        $startDate = $request->input('start_date', Carbon::today()->toDateString());
        $endDate = $request->input('end_date', Carbon::today()->toDateString());
        $search = $request->input('search');
        $medicoId = $request->input('medico_id');
        $status = $request->input('status');

        // Búsqueda desacoplada de la fecha (igual que Worklist): con búsqueda y sin
        // fechas explícitas, se busca en todo el histórico. "Limpiar fechas" manda
        // start_date/end_date vacíos explícitos → histórico completo.
        $hasExplicitDates = $request->filled('start_date') || $request->filled('end_date');
        $clearedDates = $request->has('start_date') && ! $request->filled('start_date');
        $applyDateFilter = ! $clearedDates && (! $search || $hasExplicitDates);

        // Bandeja del RIS: estudios interpretables. NUNCA agendados (el paciente aún
        // no está en el edificio) ni cancelados.
        $query = Study::with(['patient', 'studyTypes.materials:id,name', 'branch', 'interpretations.studyType',
            'consentForms', 'materialConsumptions.material:id,name', 'diagnoses'])
            ->whereNotIn('status', [StudyStatus::CANCELADO->value, StudyStatus::AGENDADO->value]);

        if ($user->role !== UserRole::ADMIN && $user->branch_id) {
            $query->where('branch_id', $user->branch_id);
        }

        if ($applyDateFilter && $startDate) {
            $query->whereDate('study_date', '>=', $startDate);
        }
        if ($applyDateFilter && $endDate) {
            $query->whereDate('study_date', '<=', $endDate);
        }

        if ($search) {
            $query->whereHas('patient', function ($q) use ($search) {
                $q->where('first_name', 'like', "%{$search}%")
                    ->orWhere('paternal_last_name', 'like', "%{$search}%")
                    ->orWhere('maternal_last_name', 'like', "%{$search}%");
            });
        }

        // Filtro por médico que interpreta.
        if ($medicoId) {
            $query->where('radiologist_id', $medicoId);
        }

        if ($status) {
            $query->where('status', $status);
        }

        $studies = $query->orderBy('study_date', 'desc')->get();
        $materials = Material::where('active', true)->get();

        // Catálogos de filtro: médicos que interpretan + estados visibles en la
        // bandeja (todos menos Agendado/Cancelado, que están excluidos siempre).
        $radiologists = \App\Models\User::where('role', UserRole::MEDICO)
            ->where('active', true)->get(['id', 'name']);
        $statuses = collect(StudyStatus::cases())
            ->reject(fn ($s) => in_array($s, [StudyStatus::AGENDADO, StudyStatus::CANCELADO]))
            ->map(fn ($s) => ['value' => $s->value, 'label' => $s->label()])
            ->values();

        return Inertia::render('Interpretations', [
            'studies' => $studies,
            'materials' => $materials,
            'radiologists' => $radiologists,
            'statuses' => $statuses,
            'consentTypes' => \App\Models\ConsentForm::TYPES,
            'diagnosisKinds' => \App\Models\StudyDiagnosis::KINDS,
            'canWriteNotes' => \Illuminate\Support\Facades\Gate::allows('escribir-nota-clinica'),
            'filters' => [
                'start_date' => $applyDateFilter ? $startDate : '',
                'end_date' => $applyDateFilter ? $endDate : '',
                'search' => $search,
                'medico_id' => $medicoId,
                'status' => $status,
            ],
            // Flash de sesión (mismo patrón que Inventory/Agenda) para confirmar el envío de resultados.
            'successMessage' => session('success'),
            'errorMessage' => session('error'),
        ]);
    }

    /**
     * Save/update the interpretation report text.
     */
    public function store(Request $request)
    {
        $request->validate([
            'study_id' => 'required|exists:studies,id',
            'study_type_id' => 'required|exists:study_types,id',
            'text' => 'required|string',
        ]);

        $studyId = $request->study_id;
        $studyTypeId = $request->study_type_id;
        $text = $request->text;
        $user = Auth::user();

        // Solo estudios de la sucursal del usuario (los que le muestra el listado): sin IDOR por id.
        $this->authorizeBranch(Study::findOrFail($studyId));

        DB::transaction(function () use ($studyId, $studyTypeId, $text, $user) {
            // Find existing current interpretation for this study & study type
            $existing = Interpretation::where('study_id', $studyId)
                ->where('study_type_id', $studyTypeId)
                ->where('is_current', true)
                ->first();

            if ($existing) {
                // If it is already approved, we version it by marking it as not current
                // and creating a new version!
                $existing->update(['is_current' => null]);
                $version = $existing->version + 1;
            } else {
                $version = 1;
            }

            // Create new interpretation
            Interpretation::create([
                'study_id' => $studyId,
                'study_type_id' => $studyTypeId,
                'user_id' => $user->id,
                'text' => $text,
                'is_current' => true,
                'version' => $version,
                'status' => 9, // En revisión
            ]);

            // Al recibir su primera interpretación, un estudio recién registrado (EN_PROCESO)
            // pasa a "En revisión" (EN_REVISION), en sincronía con el estado de la interpretación
            // creada arriba (status = 9 / En revisión). No existen casos REGISTRADO/INTERPRETANDO
            // en App\Enums\StudyStatus; los nombres correctos son EN_PROCESO (1) y EN_REVISION (9).
            $study = Study::find($studyId);
            if ($study->status == StudyStatus::EN_PROCESO) {
                $study->update(['status' => StudyStatus::EN_REVISION]);
            }
        });

        return redirect()->back()->with('success', 'Interpretación guardada como borrador.');
    }

    /**
     * Approve the interpretation.
     */
    public function approve(Request $request, $id)
    {
        $interpretation = Interpretation::with('study')->findOrFail($id);
        $this->authorizeBranch($interpretation->study);

        // Inmutabilidad (NOM-004): solo se aprueba la versión vigente y una sola vez. Antes se podía
        // «re-aprobar» una versión ya aprobada (cambiaba approved_by/approved_at) o una reemplazada.
        if (! $interpretation->is_current || (int) $interpretation->status === StudyStatus::APROBADO->value) {
            return redirect()->back()->with('error', 'Solo se aprueba la versión vigente que aún no está aprobada.');
        }

        DB::transaction(function () use ($interpretation) {
            $interpretation->update([
                'status' => 11, // Aprobado
                'approved_at' => Carbon::now(),
                'approved_by' => Auth::id(), // quien APRUEBA (puede no ser el autor)
            ]);

            // Sello criptográfico del contenido aprobado (cadena tamper-evident).
            app(\App\Services\DocumentSealService::class)->seal($interpretation, $interpretation->only([
                'study_id', 'study_type_id', 'user_id', 'text', 'version', 'approved_by',
            ]));

            // Check if all interpretable study types in this study have approved interpretations
            $study = $interpretation->study;
            $interpretableCount = $study->studyTypes()->where('is_interpretable', true)->count();
            
            $approvedCount = Interpretation::where('study_id', $study->id)
                ->where('status', 11)
                ->where('is_current', true)
                ->count();

            if ($approvedCount >= $interpretableCount) {
                $study->update(['status' => StudyStatus::PARA_ENTREGA]);
            }
        });

        return redirect()->back()->with('success', 'Interpretación aprobada de forma exitosa.');
    }

    /**
     * Genera y transmite el PDF de resultados (dompdf) de la versión vigente
     * de la interpretación. Incluye firma + cédula del médico y QR tokenizado.
     */
    public function showPdf(Request $request, $id, InterpretationPdfService $pdfService)
    {
        $interpretation = Interpretation::with(['study.patient', 'studyType'])->findOrFail($id);
        $this->authorizeBranch($interpretation->study);

        $pdf = $pdfService->build($interpretation);

        // Bitácora de acceso a PHI (append-only).
        AuditLog::create([
            'user_id' => Auth::id(),
            'action' => 'INTERPRETATION_PDF_VIEW',
            'patient_id' => $interpretation->study->patient_id,
            'study_id' => $interpretation->study_id,
            'model_type' => Interpretation::class,
            'model_id' => $interpretation->id,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return $pdf->stream($pdfService->filename($interpretation));
    }

    /**
     * Envía por correo al paciente el PDF de resultados (PDF adjunto + enlace
     * tokenizado).
     */
    public function sendEmail(Request $request, $id, InterpretationPdfService $pdfService)
    {
        $interpretation = Interpretation::with(['study.patient', 'studyType'])->findOrFail($id);
        $study = $interpretation->study;
        $this->authorizeBranch($study);
        $patient = $study->patient;

        // Solo se entregan reportes aprobados (el borrador no es un resultado oficial).
        if ((int) $interpretation->status !== StudyStatus::APROBADO->value) {
            return redirect()->back()->with('error', 'Solo se pueden enviar reportes aprobados.');
        }

        if (! $patient->email) {
            return redirect()->back()->with('error', 'El paciente no tiene correo electrónico registrado.');
        }

        // El correo lleva el mismo enlace tokenizado (result_tokens, 72 h) que codifica el QR del PDF.
        $token = ResultToken::issueFor($study);
        $portalUrl = PublicUrl::route('results.token', ['token' => $token->token]);

        Mail::to($patient->email)->send(new InterpretationResultMail($interpretation, $portalUrl));

        // Bitácora del envío de PHI (append-only). El detalle va en new_values
        // porque audit_log no tiene columna description (deuda conocida).
        AuditLog::create([
            'user_id' => Auth::id(),
            'action' => 'RESULT_EMAIL_SENT',
            'patient_id' => $patient->id,
            'study_id' => $study->id,
            'model_type' => Interpretation::class,
            'model_id' => $interpretation->id,
            'new_values' => [
                'email' => $patient->email,
                'interpretation_version' => $interpretation->version,
            ],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return redirect()->back()->with('success', "Resultados enviados a {$patient->email}.");
    }

    /**
     * IDOR por sucursal (revisión 2026-11-23): el listado ya filtra por la sucursal del usuario; el
     * PDF, el correo, guardar y aprobar por id tienen que aplicar la misma regla. Fuera de ella,
     * 404 (no revela que el estudio existe).
     */
    private function authorizeBranch(Study $study): void
    {
        abort_unless(Gate::allows('ver-sucursal', $study->branch_id), 404);
    }
}
