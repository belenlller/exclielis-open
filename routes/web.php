<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\WorklistController;
use App\Http\Controllers\PaymentController;
use Illuminate\Support\Facades\Route;

// Authentication Routes
Route::get('/', [AuthController::class, 'showLoginForm'])->name('login');
Route::get('/login', [AuthController::class, 'showLoginForm']);
Route::post('/login', [AuthController::class, 'login']);
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

// Recuperación de contraseña (password broker nativo). POSTs con freno de 6 por minuto
// contra enumeración/abuso; la respuesta de solicitud es siempre neutra. Cada freno tiene
// nombre y contador propio (AppServiceProvider::defineRateLimiters).
Route::middleware('guest')->group(function () {
    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])
        ->middleware('throttle:olvide-contrasena')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'reset'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])
        ->middleware('throttle:restablecer-contrasena')->name('password.update');
});

// Protected Routes (Required Auth middleware)
Route::middleware(['auth'])->group(function () {
    // Worklist Dashboard — matriz de acceso por pantalla
    Route::middleware('can:ver-worklist')->group(function () {
        Route::get('/main', [WorklistController::class, 'index'])->name('worklist');
        Route::post('/studies', [WorklistController::class, 'store'])->name('studies.store');
        // GUARDAR de recepción (8→1, paciente en el edificio) y entrega (3→4 + a quién)
        Route::put('/studies/{id}', [WorklistController::class, 'update'])->name('studies.update');
        Route::post('/studies/{id}/deliver', [WorklistController::class, 'deliver'])->name('studies.deliver');
    });
    
    // Autocompletes — revisión 2026-11-23: antes cualquier sesión (técnico, dependencia) listaba
    // pacientes con correo y teléfono. Pacientes: Worklist y Agenda; médicos: Worklist.
    Route::get('/patients/autocomplete', [WorklistController::class, 'autocompletePatients'])->middleware('can:buscar-pacientes')->name('patients.autocomplete');
    Route::get('/doctors/autocomplete', [WorklistController::class, 'autocompleteDoctors'])->middleware('can:ver-worklist')->name('doctors.autocomplete');

    // POS Checkout — solo quien cobra (admin/administrativo/capturista)
    Route::post('/payments', [PaymentController::class, 'store'])->middleware('can:cobrar')->name('payments.store');

    // Nota de venta / recibo imprimible de un pago — mismo Gate que el cobro; la sucursal se
    // comprueba en el controlador (revisión 2026-11-23).
    Route::get('/payments/{id}/receipt', [PaymentController::class, 'receipt'])->middleware('can:cobrar')->name('payments.receipt');

    // Captura de resultados de analito — gate capturar-resultado
    // (admin/administrativo/técnico, provisional a confirmar por el responsable del producto). Versionado
    // inmutable + flag derivado viven en el dominio; el endpoint solo valida y audita.
    Route::post('/results', [\App\Http\Controllers\ResultController::class, 'store'])
        ->middleware('can:capturar-resultado')->name('results.store');
    // Vista de captura: JSON ligero con los analitos ordenados del
    // estudio + resultado vigente + bandera derivada y PINTADA server-side.
    Route::get('/studies/{study}/results', [\App\Http\Controllers\ResultController::class, 'index'])
        ->middleware('can:capturar-resultado')->name('results.index');
    // Página de captura: render Inertia de la UI Vue que consume el
    // mismo payload (bandera pintada server-side) y postea a `results.store`.
    Route::get('/studies/{study}/capturar', [\App\Http\Controllers\ResultController::class, 'capture'])
        ->middleware('can:capturar-resultado')->name('results.capture');
    // Hoja de resultados de analito en PDF: impreso trazable con folio+QR.
    // Gate de staff por ahora; la entrega al paciente por el portal espera la decisión del
    // flujo de validación (solo resultados validados son visibles al paciente).
    Route::get('/studies/{study}/hoja-resultados/pdf', [\App\Http\Controllers\ResultController::class, 'resultSheetPdf'])
        ->middleware('can:capturar-resultado')->name('results.analyte-pdf');

    // Dashboard & KPIs
    Route::get('/dashboard', [\App\Http\Controllers\DashboardController::class, 'index'])->name('dashboard');

    // Procedimientos (ex-Interpretaciones — multimodal: la interpretación radiológica
    // es un tipo de procedimiento; cirugía es otro) — matriz de pantalla
    Route::get('/procedimientos', [\App\Http\Controllers\InterpretationController::class, 'index'])->middleware('can:ver-interpretaciones')->name('procedures.index');
    Route::get('/interpretations', [\App\Http\Controllers\InterpretationController::class, 'index'])->middleware('can:ver-interpretaciones')->name('interpretations.index');
    Route::post('/interpretations', [\App\Http\Controllers\InterpretationController::class, 'store'])->middleware('can:escribir-interpretacion')->name('interpretations.store');
    Route::post('/interpretations/{id}/approve', [\App\Http\Controllers\InterpretationController::class, 'approve'])->middleware('can:aprobar-interpretacion')->name('interpretations.approve');
    // PDF y correo: mismo Gate que la pantalla; la sucursal del estudio se comprueba en el controlador.
    Route::get('/interpretations/{id}/pdf', [\App\Http\Controllers\InterpretationController::class, 'showPdf'])->middleware('can:ver-interpretaciones')->name('interpretations.pdf');
    // Envío del PDF de resultados al correo del paciente (solo reportes aprobados; queda en audit_log)
    Route::post('/interpretations/{id}/email', [\App\Http\Controllers\InterpretationController::class, 'sendEmail'])->middleware('can:ver-interpretaciones')->name('interpretations.email');

    // Documentación clínica del procedimiento (anestesia, checklist, consentimientos, enfermería)
    Route::middleware('can:ver-interpretaciones')->group(function () {
        Route::post('/studies/{id}/consents', [\App\Http\Controllers\ProcedureClinicalController::class, 'storeConsent'])->name('procedures.consents.store');
        Route::post('/consents/{id}/sign', [\App\Http\Controllers\ProcedureClinicalController::class, 'signConsent'])->name('procedures.consents.sign');
        Route::put('/studies/{id}/materials', [\App\Http\Controllers\ProcedureClinicalController::class, 'syncMaterials'])->name('procedures.materials');
        // Diagnósticos CIE + cama del paciente
        Route::post('/studies/{id}/diagnoses', [\App\Http\Controllers\ProcedureClinicalController::class, 'storeDiagnosis'])->name('procedures.diagnoses.store');
        Route::delete('/diagnoses/{id}', [\App\Http\Controllers\ProcedureClinicalController::class, 'destroyDiagnosis'])->name('procedures.diagnoses.destroy');
        Route::get('/cie/search', [\App\Http\Controllers\ProcedureClinicalController::class, 'searchCie'])->name('cie.search');
    });

    // Catalogs (Services, Payers, Users) — solo gestión administrativa
    Route::middleware('can:gestionar-catalogos')->group(function () {
        Route::get('/catalogs', [\App\Http\Controllers\CatalogController::class, 'index'])->name('catalogs.index');
        Route::get('/servicios', [\App\Http\Controllers\CatalogController::class, 'index'])->name('catalogs.services');
        Route::get('/dependencias', [\App\Http\Controllers\CatalogController::class, 'index'])->name('catalogs.payers');
        Route::get('/u', [\App\Http\Controllers\CatalogController::class, 'index'])->name('catalogs.users');
        Route::post('/catalogs/services', [\App\Http\Controllers\CatalogController::class, 'storeService'])->name('catalogs.services.store');
        Route::post('/catalogs/payers', [\App\Http\Controllers\CatalogController::class, 'storePayer'])->name('catalogs.payers.store');
        // Usuarios: solo Admin (revisión 2026-11-23). La pantalla ya era solo de Admin, pero estas dos
        // acciones aceptaban al Administrativo: con un POST se creaba un Admin, o le cambiaba correo,
        // contraseña y PIN a cualquiera (escalada de privilegios).
        Route::post('/catalogs/users', [\App\Http\Controllers\CatalogController::class, 'storeUser'])->middleware('can:es-admin')->name('catalogs.users.store');
        Route::post('/catalogs/users/{id}/pin', [\App\Http\Controllers\CatalogController::class, 'updatePin'])->middleware('can:es-admin')->name('catalogs.users.pin');
    });

    // Finances — solo gestión administrativa
    Route::middleware('can:ver-finanzas')->group(function () {
        Route::get('/finances', [\App\Http\Controllers\FinanceController::class, 'index'])->name('finances.index');
        Route::post('/finances/accounts', [\App\Http\Controllers\FinanceController::class, 'storeBankAccount'])->name('finances.accounts.store');
        Route::post('/finances/entries', [\App\Http\Controllers\FinanceController::class, 'storeEntry'])->name('finances.entries.store');
    });

    // Reports (Directivo, Áreas, Corte de Caja, Sabana)
    Route::middleware('can:ver-reportes')->group(function () {
        Route::get('/reports', [\App\Http\Controllers\ReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/export', [\App\Http\Controllers\ReportController::class, 'export'])->name('reports.export');
    });

    // Captura asistida por IA: foto de identificación → borrador de datos del paciente.
    // El Gate va antes del saldo: un rol sin alta de pacientes no consume créditos de IA.
    Route::post('/patients/scan-id', [\App\Http\Controllers\AiCaptureController::class, 'scanPatientId'])
        ->middleware(['can:registrar-paciente', 'ai.balance'])->name('patients.scan-id');

    // Créditos de IA (panel admin: saldo, resumen de uso, recarga).
    Route::get('/ai-credits', [\App\Http\Controllers\AiCreditController::class, 'index'])->name('ai-credits.index');
    Route::post('/ai-credits/recharge', [\App\Http\Controllers\AiCreditController::class, 'rechargeManual'])->name('ai-credits.recharge');
    Route::post('/ai-credits/stripe-intent', [\App\Http\Controllers\AiCreditController::class, 'createStripeIntent'])->name('ai-credits.stripe-intent');

    // Patients & Clinical History — matriz de pantalla
    Route::middleware('can:ver-pacientes')->group(function () {
        Route::get('/patients', [\App\Http\Controllers\PatientsController::class, 'index'])->name('patients.index');
        Route::post('/patients', [\App\Http\Controllers\PatientsController::class, 'store'])->name('patients.store');
        Route::get('/patients/history', [\App\Http\Controllers\PatientsController::class, 'history'])->name('patients.history');

        // Expediente clínico (multimodal): resumen, antecedentes, notas, adjuntos
        Route::get('/patients/{id}/expediente', [\App\Http\Controllers\ExpedienteController::class, 'show'])->name('expediente.show');
        Route::post('/patients/{id}/allergies', [\App\Http\Controllers\ExpedienteController::class, 'storeAllergy'])->name('expediente.allergies.store');
        Route::delete('/allergies/{id}', [\App\Http\Controllers\ExpedienteController::class, 'destroyAllergy'])->name('expediente.allergies.destroy');
        Route::post('/patients/{id}/antecedents', [\App\Http\Controllers\ExpedienteController::class, 'storeAntecedent'])->name('expediente.antecedents.store');
        Route::delete('/antecedents/{id}', [\App\Http\Controllers\ExpedienteController::class, 'destroyAntecedent'])->name('expediente.antecedents.destroy');
        Route::post('/patients/{id}/files', [\App\Http\Controllers\ExpedienteController::class, 'storeFile'])->name('expediente.files.store');
        Route::get('/clinical-files/{id}', [\App\Http\Controllers\ExpedienteController::class, 'downloadFile'])->name('expediente.files.download');

        // Pacientes fijados: atajo omnipresente del header. El pin es
        // personal (ownership en el controlador, sin IDOR). `index` = JSON ligero
        // que alimenta el menú global bajo demanda.
        Route::get('/pinned-patients', [\App\Http\Controllers\PinnedPatientController::class, 'index'])->name('pinned-patients.index');
        Route::post('/patients/{patient}/pin', [\App\Http\Controllers\PinnedPatientController::class, 'store'])->name('pinned-patients.store');
        Route::delete('/pinned-patients/{pinnedPatient}', [\App\Http\Controllers\PinnedPatientController::class, 'destroy'])->name('pinned-patients.destroy');
    });

    // Notas clínicas: solo médicos/admin (NOM-004). FUERA del grupo ver-pacientes:
    // el médico escribe notas quirúrgicas desde Procedimientos aunque no vea Pacientes.
    Route::post('/patients/{id}/notes', [\App\Http\Controllers\ExpedienteController::class, 'storeNote'])->middleware('can:escribir-nota-clinica')->name('expediente.notes.store');
    Route::post('/clinical-notes/{id}/finalize', [\App\Http\Controllers\ExpedienteController::class, 'finalizeNote'])->middleware('can:escribir-nota-clinica')->name('expediente.notes.finalize');

    // Agenda / Scheduling — matriz de pantalla
    Route::middleware('can:ver-agenda')->group(function () {
        Route::get('/agenda', [\App\Http\Controllers\AgendaController::class, 'index'])->name('agenda.index');
        Route::post('/agenda/appointments', [\App\Http\Controllers\AgendaController::class, 'store'])->name('agenda.store');
        Route::get('/agenda/events', [\App\Http\Controllers\AgendaController::class, 'events'])->name('agenda.events');
        Route::get('/agenda/study-types', [\App\Http\Controllers\AgendaController::class, 'searchStudyTypes'])->name('agenda.studytypes');
        Route::post('/agenda/blocks', [\App\Http\Controllers\AgendaController::class, 'storeBlock'])->name('agenda.blocks.store');
        Route::delete('/agenda/blocks/{id}', [\App\Http\Controllers\AgendaController::class, 'destroyBlock'])->name('agenda.blocks.destroy');

        // Alta rápida de paciente desde la agenda
        Route::post('/patients/quick', [\App\Http\Controllers\PatientsController::class, 'quickStore'])->name('patients.quick');
    });

    // Autoguardado transversal de formularios (form_drafts)
    Route::get('/drafts/{formKey}', [\App\Http\Controllers\FormDraftController::class, 'show'])->name('drafts.show');
    Route::put('/drafts/{formKey}', [\App\Http\Controllers\FormDraftController::class, 'store'])->name('drafts.store');
    Route::delete('/drafts/{formKey}', [\App\Http\Controllers\FormDraftController::class, 'destroy'])->name('drafts.destroy');

    // Inventory — admin/administrativo + técnico
    Route::middleware('can:gestionar-inventario')->group(function () {
        Route::get('/inventory', [\App\Http\Controllers\InventoryController::class, 'index'])->name('inventory.index');
        // CEYE: cargas de esterilización + trazabilidad carga→procedimiento
        // Camas y carro rojo (gestión)
        Route::post('/inventory/materials', [\App\Http\Controllers\InventoryController::class, 'storeMaterial'])->name('inventory.materials.store');
        Route::post('/inventory/stock', [\App\Http\Controllers\InventoryController::class, 'addStock'])->name('inventory.stock.add');
        Route::post('/inventory/transfer', [\App\Http\Controllers\InventoryController::class, 'transfer'])->name('inventory.transfer');
    });

    // Legal Documents
    Route::middleware('can:gestionar-legales')->group(function () {
        Route::get('/documentoslegales', [\App\Http\Controllers\LegalDocumentController::class, 'index'])->name('legals.index');
        Route::post('/documentoslegales/{id}', [\App\Http\Controllers\LegalDocumentController::class, 'update'])->name('legals.update');
    });

    // Marketing (Admin Panel)
    Route::middleware('can:gestionar-marketing')->group(function () {
        Route::get('/marketing', [\App\Http\Controllers\MarketingPageController::class, 'index'])->name('marketing.index');
        Route::post('/marketing', [\App\Http\Controllers\MarketingPageController::class, 'store'])->name('marketing.store');
        Route::post('/marketing/{id}', [\App\Http\Controllers\MarketingPageController::class, 'update'])->name('marketing.update');
        Route::delete('/marketing/{id}', [\App\Http\Controllers\MarketingPageController::class, 'destroy'])->name('marketing.destroy');
    });

    // Secure Result Token generation (internal endpoint). Revisión 2026-11-23: antes cualquier sesión
    // emitía el enlace del paciente de cualquier estudio (y con él veía sus resultados).
    Route::post('/studies/{id}/token', [\App\Http\Controllers\ResultPortalController::class, 'generateToken'])
        ->middleware('can:emitir-enlace-paciente')->name('studies.token');
});

// Portal público de resultados: SIN login por ID + fecha de nacimiento.
// Acceso únicamente por token opaco (QR/correo/WhatsApp del staff) o magic-link de
// autoservicio. La solicitud de enlace lleva freno de 3/min (throttle:portal-solicitar-enlace) y respuesta neutra
// (anti-enumeración de correos); todo queda en audit_log.
// `portal.secure`: todas las respuestas, redirecciones de error incluidas, salen con
// no-store + noindex + Referrer-Policy no-referrer.
Route::middleware('portal.secure')->group(function () {
    Route::get('/resultados', [\App\Http\Controllers\ResultPortalController::class, 'index'])->name('results.portal');
    Route::post('/resultados/solicitar-enlace', [\App\Http\Controllers\ResultPortalController::class, 'requestLink'])
        ->middleware('throttle:portal-solicitar-enlace')->name('results.request-link');
    Route::get('/resultados/ver/{token}', [\App\Http\Controllers\ResultPortalController::class, 'accessByToken'])->name('results.token');
    Route::get('/resultados/dashboard', [\App\Http\Controllers\ResultPortalController::class, 'dashboard'])->name('results.dashboard');
    Route::post('/resultados/logout', [\App\Http\Controllers\ResultPortalController::class, 'logout'])->name('results.logout');
    Route::get('/resultados/pdf/{studyId}', [\App\Http\Controllers\ResultPortalController::class, 'downloadPdf'])->name('results.pdf');
    // Hoja de resultados de analito por el portal: acceso del paciente dueño
    // (sesión) o staff; gate de entrega + audit_log dentro del controlador (no IDOR).
    Route::get('/resultados/analitos/{studyId}/pdf', [\App\Http\Controllers\ResultPortalController::class, 'analyteResultsPdf'])->name('results.analyte-portal-pdf');
});

// Webhook de Stripe para recargas de créditos de IA (público; firma verificada en el controlador, CSRF exento).
Route::post('/stripe/webhook', [\App\Http\Controllers\AiCreditController::class, 'stripeWebhook'])->name('stripe.webhook');

// Public Marketing Campaign Views
Route::get('/mk/ver/{slug}', [\App\Http\Controllers\MarketingPageController::class, 'showPublic'])->name('marketing.public');
