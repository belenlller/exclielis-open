<?php

namespace App\Http\Controllers;

use App\Enums\StudyStatus;
use App\Mail\PortalAccessLinkMail;
use App\Models\AuditLog;
use App\Models\Patient;
use App\Models\ResultToken;
use App\Models\Study;
use App\Services\AnalyteResultSheetPdfService;
use App\Support\PublicUrl;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Portal público de resultados.
 *
 * Ya NO existe "login" de paciente con ID + fecha de nacimiento (credencial adivinable).
 * El único acceso es por token opaco (`result_tokens`):
 *  - entregado por el staff (QR del PDF, correo, WhatsApp), o
 *  - solicitado por el propio paciente vía magic-link a su correo registrado.
 */
class ResultPortalController extends Controller
{
    /** Máximo de pacientes distintos a los que se envía enlace por un mismo correo. */
    private const MAX_LINKS_PER_REQUEST = 5;

    /**
     * Estados de la máquina en los que el laboratorio YA llevó el
     * estudio a un punto ENTREGABLE al paciente. La hoja de resultados de analito solo se
     * expone al paciente cuando el estudio alcanzó uno de estos estados; un estudio en
     * proceso NO filtra resultados sin terminar por el portal.
     *
     * NOTA: el rol/estado de validación técnica-médica
     * POR RESULTADO definitivo sigue pendiente de decisión de producto (se cruza con el rol
     * capturador, hoy PROVISIONAL). Mientras esa decisión no exista, este gate por
     * estado del estudio es la compuerta CONSERVADORA — reversible: al llegar la decisión se
     * reemplaza por la bandera de validación por-resultado sin tocar el resto del flujo.
     *
     * Pública porque WorklistController la usa para no pasar a otro paciente una orden que el portal
     * ya entrega (revisión 2026-11-23): si cambia la regla de entrega, cambia también allá.
     */
    public const PATIENT_DELIVERABLE_STATUSES = [
        StudyStatus::PARA_ENTREGA,
        StudyStatus::ENTREGADO,
        StudyStatus::APROBADO,
    ];

    /**
     * ¿El usuario con sesión de staff puede ver el informe o la hoja de ESTE estudio por el portal?
     *
     * Antes bastaba `Auth::check()`: cualquier sesión (técnico, recepción, dependencia) bajaba el PDF
     * de CUALQUIER paciente cambiando el id en la URL (revisión 2026-11-23). Ahora hace falta el Gate
     * de la pantalla de origen y que el estudio sea de su sucursal (`ver-sucursal`).
     */
    private function clinicUserMaySee(Study $study, string $gate): bool
    {
        $user = Auth::user();

        return $user !== null
            && Gate::forUser($user)->allows($gate)
            && Gate::forUser($user)->allows('ver-sucursal', $study->branch_id);
    }

    /** ¿La sesión de portal pertenece al paciente dueño del estudio? (comparación estricta). */
    private function isOwningPatient(Study $study): bool
    {
        return session()->has('patient_auth_id')
            && (int) session('patient_auth_id') === (int) $study->patient_id;
    }

    /** ¿El estudio está en un estado entregable al paciente (verdad #5)? */
    private function isPatientDeliverable(Study $study): bool
    {
        return in_array($study->status, self::PATIENT_DELIVERABLE_STATUSES, true);
    }

    /**
     * Página pública del portal: explica el acceso por enlace/QR y ofrece el
     * formulario de "solicitar un nuevo enlace" por correo. Sin credenciales.
     */
    public function index(): Response|RedirectResponse
    {
        if (session()->has('patient_auth_id')) {
            return redirect()->route('results.dashboard');
        }

        return Inertia::render('ResultPortal', [
            'error' => session('error'),
            'success' => session('success'),
            'status' => session('status'),
        ]);
    }

    /**
     * Magic-link de autoservicio: el paciente escribe su correo y, si existe un
     * paciente con ese correo y al menos un estudio, se le envía un enlace
     * tokenizado nuevo (7 días). La respuesta es SIEMPRE neutra — nunca revela si
     * el correo está registrado (anti-enumeración) — y la ruta lleva freno de 3/min (throttle:portal-solicitar-enlace).
     *
     * Si varios pacientes comparten el correo (p. ej. familiares), se envía un
     * correo con su enlace POR CADA paciente (máx. 5, los de registro más
     * reciente): cada enlace abre solo el expediente de ese paciente.
     */
    public function requestLink(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => 'required|email:rfc',
        ]);

        $email = mb_strtolower(trim($validated['email']));

        // Bitácora del intento (append-only). Se registra SIEMPRE, exista o no el
        // correo; el detalle va en new_values porque audit_log no tiene description.
        AuditLog::create([
            'user_id' => null, // solicitud anónima desde el portal público
            'action' => 'PORTAL_LINK_REQUESTED',
            'new_values' => ['email' => $email],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        $patients = Patient::where('email', $email)
            ->whereHas('studies')
            ->orderByDesc('id')
            ->limit(self::MAX_LINKS_PER_REQUEST)
            ->get();

        foreach ($patients as $patient) {
            $study = $patient->studies()->orderByDesc('study_date')->orderByDesc('id')->first();

            // 7 días de vigencia para comodidad del paciente; los QR/correos del
            // staff conservan 72 h (parámetro de issueFor, no cambio global).
            $token = ResultToken::issueFor($study, ResultToken::SELF_SERVICE_TTL_HOURS);
            $portalUrl = PublicUrl::route('results.token', ['token' => $token->token]);

            try {
                Mail::to($email)->send(new PortalAccessLinkMail($patient, $portalUrl, $token->expires_at));

                AuditLog::create([
                    'user_id' => null,
                    'action' => 'PORTAL_LINK_SENT',
                    'patient_id' => $patient->id,
                    'study_id' => $study->id,
                    'model_type' => ResultToken::class,
                    'model_id' => $token->id,
                    'new_values' => [
                        'email' => $email,
                        'expires_at' => $token->expires_at->toIso8601String(),
                    ],
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                ]);
            } catch (\Throwable $e) {
                // Falla de SMTP: no romper la respuesta neutra ni filtrar existencia.
                Log::error('Fallo al enviar magic-link del portal de resultados', [
                    'patient_id' => $patient->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // Respuesta neutra SIEMPRE (haya o no coincidencias, falle o no el envío).
        return redirect()->route('results.portal')->with(
            'status',
            'Si encontramos tus datos, en unos minutos recibirás un correo con tu enlace de acceso. Revisa también tu bandeja de spam.'
        );
    }

    /**
     * Access results immediately using a secure magic link token.
     */
    public function accessByToken(Request $request, string $token): RedirectResponse
    {
        $resultToken = ResultToken::where('token', $token)->first();

        if (!$resultToken || !$resultToken->isValid()) {
            return redirect()->route('results.portal')->with('error', 'El enlace de acceso ya no es válido o ha expirado. Puedes solicitar un enlace nuevo aquí mismo con tu correo registrado.');
        }

        // Un-solo-uso REAL: sella el canje de forma atómica ANTES de
        // abrir la sesión de paciente. Si otra petición lo canjeó primero, markAsUsed()
        // devuelve false y rechazamos con el mismo mensaje neutro. El enlace ya no sirve
        // repetidamente dentro del TTL; el paciente re-solicita uno nuevo en el portal.
        if (!$resultToken->markAsUsed()) {
            return redirect()->route('results.portal')->with('error', 'El enlace de acceso ya no es válido o ha expirado. Puedes solicitar un enlace nuevo aquí mismo con tu correo registrado.');
        }

        $study = $resultToken->study;
        $patient = $study->patient;

        // Identificador de sesión nuevo antes de abrir la del paciente (revisión 2026-11-23), como ya
        // hace el login. Sin esto, quien lograra fijarle su cookie de sesión al paciente heredaba el
        // acceso al canjear él.
        $request->session()->regenerate();

        // Log in patient session automatically
        session([
            'patient_auth_id' => $patient->id,
            'highlight_study_id' => $study->id,
        ]);

        // Acceso de paciente a PHI: bitácora append-only (el detalle va en columnas
        // patient_id/study_id/model_*; audit_log no tiene description — deuda conocida).
        AuditLog::create([
            'user_id' => null,
            'action' => 'PATIENT_PORTAL_TOKEN_ACCESS',
            'patient_id' => $patient->id,
            'study_id' => $study->id,
            'model_type' => ResultToken::class,
            'model_id' => $resultToken->id,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return redirect()->route('results.dashboard')->with('success', "Se cargó el estudio clínico referenciado de manera segura.");
    }

    /**
     * Display patient's clinical studies and approved reports.
     */
    public function dashboard(): Response|RedirectResponse
    {
        if (!session()->has('patient_auth_id')) {
            return redirect()->route('results.portal')->with('error', 'Tu sesión expiró. Abre de nuevo tu enlace de acceso o solicita uno nuevo con tu correo.');
        }

        $patient = Patient::findOrFail(session('patient_auth_id'));

        // Load studies with approved interpretations, services, and branches.
        // `current_result_count` (sin N+1) alimenta el flag de disponibilidad de la hoja
        // de analitos: hay resultado VIGENTE que entregar (versión vigente = is_current).
        $studies = Study::with([
            'studyTypes',
            'branch',
            // Solo el informe que el paciente puede bajar: aprobado y vigente (igual que downloadPdf).
            'interpretations' => function ($query) {
                $query->where('status', StudyStatus::APROBADO)->where('is_current', true);
            }
        ])
        ->withCount(['results as current_result_count' => function ($query) {
            $query->where('is_current', true);
        }])
        ->where('patient_id', $patient->id)
        ->orderBy('study_date', 'desc')
        ->get();

        // Bandera server-side: la hoja de analitos se ofrece al paciente solo si el
        // estudio está en estado ENTREGABLE (gate de validación conservador) y tiene al
        // menos un resultado vigente. El Vue solo pinta el botón; no reimplementa la regla.
        $studies->each(function (Study $study) {
            $study->setAttribute(
                'has_analyte_results',
                $this->isPatientDeliverable($study) && $study->current_result_count > 0
            );
        });

        return Inertia::render('ResultPortalDashboard', [
            'patient' => [
                'id' => $patient->id,
                'full_name' => $patient->fullName,
                'birth_date' => $patient->birth_date instanceof Carbon ? $patient->birth_date->format('Y-m-d') : $patient->birth_date,
                'email' => $patient->email,
            ],
            // Solo lo que pinta el portal (revisión 2026-11-23). Antes viajaba el modelo completo de cada
            // estudio: notas internas de recepción, pagador, médico, técnico, a quién se entregó y el
            // texto de los informes, todo legible en el HTML de la página del paciente.
            'studies' => $studies->map(fn (Study $study) => [
                'id' => $study->id,
                'study_date' => $study->study_date?->toJSON(),
                'study_types' => $study->studyTypes->map(fn ($type) => ['id' => $type->id, 'name' => $type->name])->values(),
                'branch' => $study->branch ? ['name' => $study->branch->name] : null,
                'interpretations' => $study->interpretations->map(fn ($interp) => ['id' => $interp->id])->values(),
                'has_analyte_results' => (bool) $study->getAttribute('has_analyte_results'),
            ])->values(),
            'highlightStudyId' => session('highlight_study_id'),
            'successMessage' => session('success'),
        ]);
    }

    /**
     * Terminate patient portal session.
     */
    public function logout(): RedirectResponse
    {
        session()->forget(['patient_auth_id', 'highlight_study_id']);
        return redirect()->route('results.portal');
    }

    /**
     * Genera y transmite el PDF de resultados de un estudio para el portal del paciente.
     * Antes redirigía a interpretations.pdf (ruta con middleware auth), lo que dejaba
     * fuera al paciente con sesión de portal; ahora el PDF se genera aquí directamente.
     */
    public function downloadPdf(Request $request, $studyId, \App\Services\InterpretationPdfService $pdfService)
    {
        $study = Study::findOrFail($studyId);

        // Control de acceso: staff con la pantalla de Interpretaciones y de la sucursal del estudio,
        // O el paciente dueño de la sesión de portal (sin IDOR).
        $isClinicUser = $this->clinicUserMaySee($study, 'ver-interpretaciones');
        $isOwningPatient = $this->isOwningPatient($study);

        if (!$isClinicUser && !$isOwningPatient) {
            abort(403, 'No tiene autorización para ver este reporte clínico.');
        }

        // Find the approved interpretation (versión vigente)
        $interpretation = $study->interpretations()
            ->where('status', StudyStatus::APROBADO)
            ->where('is_current', true)
            ->first();

        if (!$interpretation) {
            abort(404, 'No se ha publicado la interpretación de este estudio clínico.');
        }

        $pdf = $pdfService->build($interpretation);

        // Bitácora de acceso a PHI (append-only).
        AuditLog::create([
            'user_id' => Auth::id(),
            'action' => 'RESULT_PDF_DOWNLOAD',
            'patient_id' => $study->patient_id,
            'study_id' => $study->id,
            'model_type' => \App\Models\Interpretation::class,
            'model_id' => $interpretation->id,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return $pdf->stream($pdfService->filename($interpretation));
    }

    /**
     * HOJA DE RESULTADOS DE ANALITO por el PORTAL del paciente.
     * Cierra el circuito abierto por el impreso: el QR del impreso ya apuntaba al portal, pero
     * el portal solo servía la interpretación heredada; ahora entrega también la hoja de
     * analitos (valores + unidad UCUM + rango + bandera derivada por `Result::flagDescriptor()`,
     * NUNCA cacheada). Reutiliza `AnalyteResultSheetPdfService` — no duplica el render.
     *
     * Acceso: usuario de clínica autenticado O el paciente DUEÑO (sesión de portal, sin IDOR).
     * Compuerta al paciente: solo estudios en estado ENTREGABLE (verdad #5) y con resultado
     * vigente — no se filtran resultados en proceso. El staff sí puede generarla en cualquier
     * estado (es su impreso interno, igual que la ruta `results.analyte-pdf`). Todo acceso a
     * PHI queda sellado en `audit_log` (append-only, sobrevive al paciente).
     */
    public function analyteResultsPdf(Request $request, $studyId, AnalyteResultSheetPdfService $pdfService)
    {
        $study = Study::findOrFail($studyId);

        // Control de acceso (sin IDOR): staff con el Gate de la hoja interna y de la sucursal del
        // estudio, O el paciente dueño de la sesión de portal.
        $isClinicUser = $this->clinicUserMaySee($study, 'capturar-resultado');
        $isOwningPatient = $this->isOwningPatient($study);

        if (!$isClinicUser && !$isOwningPatient) {
            abort(403, 'No tiene autorización para ver esta hoja de resultados.');
        }

        // Compuerta de entrega al paciente: solo estudios entregables (el staff no la aplica).
        if (!$isClinicUser && !$this->isPatientDeliverable($study)) {
            abort(404, 'La hoja de resultados de laboratorio de este estudio aún no está disponible.');
        }

        // Debe existir al menos un resultado VIGENTE que entregar.
        if (!$study->results()->where('is_current', true)->exists()) {
            abort(404, 'Este estudio aún no tiene resultados de laboratorio capturados.');
        }

        $pdf = $pdfService->build($study);

        AuditLog::create([
            'user_id' => Auth::id(), // null cuando accede el paciente por el portal
            'action' => 'ANALYTE_RESULT_SHEET_PDF',
            'patient_id' => $study->patient_id,
            'study_id' => $study->id,
            'model_type' => Study::class,
            'model_id' => $study->id,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return $pdf->stream($pdfService->filename($study));
    }

    /**
     * Create or retrieve an existing secure access token for a study.
     */
    public function generateToken(Request $request, $studyId)
    {
        // Require active clinic user session to generate tokens
        if (!Auth::check()) {
            return response()->json(['error' => 'No autorizado'], 403);
        }

        $study = Study::findOrFail($studyId);

        // El Gate de rol va en la ruta (`can:emitir-enlace-paciente`); aquí, que el estudio sea de la
        // sucursal del usuario. Fuera de ella responde como si no existiera (revisión 2026-11-23).
        abort_unless(Gate::allows('ver-sucursal', $study->branch_id), 404);

        // Reutiliza el token vigente o emite uno nuevo (mecanismo único en ResultToken::issueFor).
        $token = ResultToken::issueFor($study);

        $url = PublicUrl::route('results.token', ['token' => $token->token]);

        return response()->json([
            'success' => true,
            'url' => $url,
            'token' => $token->token,
            'expires_at' => $token->expires_at->toIso8601String(),
        ]);
    }
}
