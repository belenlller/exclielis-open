<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\StudyStatus;
use App\Enums\UserRole;
use App\Models\Analyte;
use App\Models\Interpretation;
use App\Models\LabArea;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Result;
use App\Models\Study;
use App\Models\StudyType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Revisión general del 2026-11-23: rutas que solo pedían sesión y lecturas por id sin comprobar la
 * sucursal (IDOR). Cada prueba repite la entrada que disparaba el defecto. Datos ficticios.
 */
class RevisionGeneralAccesoTest extends TestCase
{
    use RefreshDatabase;

    private int $branchA;

    private int $branchB;

    private int $payerId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->branchA = DB::table('branches')->insertGetId(['name' => 'Sucursal Norte']);
        $this->branchB = DB::table('branches')->insertGetId(['name' => 'Sucursal Sur']);
        $this->payerId = DB::table('payers')->insertGetId(['name' => 'Particular', 'active' => true]);
    }

    private function user(UserRole $role, ?int $branchId, string $email): User
    {
        return User::create([
            'name' => 'Usuario '.$role->name, 'email' => $email, 'password' => bcrypt('x'),
            'role' => $role, 'branch_id' => $branchId, 'active' => true,
        ]);
    }

    private function study(int $branchId, StudyStatus $status = StudyStatus::PARA_ENTREGA): Study
    {
        $patient = Patient::create([
            'first_name' => 'Paciente', 'paternal_last_name' => 'Ficticio', 'maternal_last_name' => 'Demo',
            'gender' => 'Femenino', 'birth_date' => '1990-01-01', 'municipality' => 'CHIHUAHUA',
            'phone_primary' => '6140000000', 'email' => 'paciente.ficticio@example.test',
        ]);

        return Study::create([
            'patient_id' => $patient->id, 'branch_id' => $branchId, 'payer_id' => $this->payerId,
            'study_date' => now(), 'status' => $status,
        ]);
    }

    private function approvedInterpretation(Study $study, ?User $signer = null): Interpretation
    {
        $area = LabArea::firstOrCreate(['code' => 'PAT'], ['name' => 'Patología Clínica']);
        $type = StudyType::create([
            'lab_area_id' => $area->id, 'name' => 'Estudio interpretable '.$study->id,
            'is_interpretable' => true, 'active' => true,
        ]);
        $study->studyTypes()->attach($type->id);

        return Interpretation::create([
            'study_id' => $study->id, 'study_type_id' => $type->id, 'user_id' => $signer?->id,
            'text' => 'Texto ficticio aprobado', 'is_current' => true, 'version' => 1,
            'status' => StudyStatus::APROBADO->value, 'approved_at' => now(), 'approved_by' => $signer?->id,
        ]);
    }

    // --- Enlace del paciente (token de un solo uso) -------------------------------------------

    public function test_tecnico_no_emite_enlace_del_paciente(): void
    {
        $study = $this->study($this->branchA);

        $this->actingAs($this->user(UserRole::TECNICO, $this->branchA, 'tec@example.test'))
            ->postJson(route('studies.token', ['id' => $study->id], false))
            ->assertForbidden();

        $this->assertDatabaseCount('result_tokens', 0);
    }

    public function test_medico_no_emite_enlace_de_estudio_de_otra_sucursal(): void
    {
        $ajeno = $this->study($this->branchB);
        $propio = $this->study($this->branchA);
        $medico = $this->user(UserRole::MEDICO, $this->branchA, 'med@example.test');

        $this->actingAs($medico)->postJson(route('studies.token', ['id' => $ajeno->id], false))->assertNotFound();
        $this->actingAs($medico)->postJson(route('studies.token', ['id' => $propio->id], false))->assertOk();
        $this->assertDatabaseCount('result_tokens', 1);
    }

    public function test_admin_emite_enlace_de_cualquier_sucursal(): void
    {
        $study = $this->study($this->branchB);

        $this->actingAs($this->user(UserRole::ADMIN, $this->branchA, 'admin@example.test'))
            ->postJson(route('studies.token', ['id' => $study->id], false))
            ->assertOk();
    }

    // --- PDF y correo de interpretaciones ----------------------------------------------------

    public function test_pdf_de_interpretacion_pide_la_pantalla_y_la_sucursal(): void
    {
        $interp = $this->approvedInterpretation($this->study($this->branchB));
        $url = route('interpretations.pdf', ['id' => $interp->id], false);

        $this->actingAs($this->user(UserRole::RECEPCION, $this->branchB, 'rec@example.test'))->get($url)->assertForbidden();
        $this->actingAs($this->user(UserRole::MEDICO, $this->branchA, 'med@example.test'))->get($url)->assertNotFound();
        $this->assertDatabaseMissing('audit_log', ['action' => 'INTERPRETATION_PDF_VIEW']);
    }

    public function test_correo_de_resultados_pide_la_pantalla(): void
    {
        $interp = $this->approvedInterpretation($this->study($this->branchA));

        $this->actingAs($this->user(UserRole::TECNICO, $this->branchA, 'tec@example.test'))
            ->post(route('interpretations.email', ['id' => $interp->id], false))
            ->assertForbidden();
        $this->assertDatabaseMissing('audit_log', ['action' => 'RESULT_EMAIL_SENT']);
    }

    public function test_aprobar_no_reaprueba_ni_toca_otra_sucursal(): void
    {
        $firmante = $this->user(UserRole::MEDICO, $this->branchA, 'firma@example.test');
        $otro = $this->user(UserRole::MEDICO, $this->branchA, 'otro@example.test');
        $interp = $this->approvedInterpretation($this->study($this->branchA), $firmante);

        // Re-aprobar una versión ya aprobada no cambia quién la aprobó (inmutable).
        $this->actingAs($otro)->post(route('interpretations.approve', ['id' => $interp->id], false))
            ->assertRedirect()->assertSessionHas('error');
        $this->assertSame($firmante->id, (int) $interp->fresh()->approved_by);

        // Una versión reemplazada (is_current = NULL) tampoco se aprueba.
        $vieja = $this->approvedInterpretation($this->study($this->branchA));
        $vieja->forceFill(['is_current' => null, 'status' => 9, 'approved_at' => null, 'approved_by' => null])->save();
        $this->actingAs($otro)->post(route('interpretations.approve', ['id' => $vieja->id], false))
            ->assertSessionHas('error');
        $this->assertNull($vieja->fresh()->approved_by);

        // Médico de otra sucursal: 404.
        $ajena = $this->approvedInterpretation($this->study($this->branchB));
        $ajena->forceFill(['status' => 9, 'approved_at' => null, 'approved_by' => null])->save();
        $this->actingAs($otro)->post(route('interpretations.approve', ['id' => $ajena->id], false))->assertNotFound();
        $this->assertNull($ajena->fresh()->approved_by);
    }

    // --- PDF del portal por sesión de staff ---------------------------------------------------

    public function test_portal_no_da_pdf_a_cualquier_sesion_de_staff(): void
    {
        $study = $this->study($this->branchA);
        $this->approvedInterpretation($study);

        // Antes bastaba Auth::check(): recepción bajaba el informe de cualquier paciente.
        $this->actingAs($this->user(UserRole::RECEPCION, $this->branchA, 'rec@example.test'))
            ->get(route('results.pdf', ['studyId' => $study->id], false))
            ->assertForbidden();
        $this->actingAs($this->user(UserRole::MEDICO, $this->branchB, 'med@example.test'))
            ->get(route('results.pdf', ['studyId' => $study->id], false))
            ->assertForbidden();
    }

    public function test_portal_hoja_de_analitos_pide_gate_de_hoja_y_sucursal(): void
    {
        $study = $this->study($this->branchA, StudyStatus::EN_PROCESO);
        $area = LabArea::create(['name' => 'Hematología', 'code' => 'HEM']);
        $type = StudyType::create(['lab_area_id' => $area->id, 'name' => 'Biometría', 'is_interpretable' => true, 'active' => true]);
        $study->studyTypes()->attach($type->id);
        $analyte = Analyte::create(['study_type_id' => $type->id, 'name' => 'Hemoglobina', 'loinc_code' => '718-7',
            'unit_ucum' => 'g/dL', 'decimals' => 1, 'active' => true]);
        Result::recordForStudy($study, $analyte->id, ['value_num' => 14.0, 'unit_ucum' => 'g/dL']);
        $url = route('results.analyte-portal-pdf', ['studyId' => $study->id], false);

        $this->actingAs($this->user(UserRole::RECEPCION, $this->branchA, 'rec@example.test'))->get($url)->assertForbidden();
        $this->actingAs($this->user(UserRole::TECNICO, $this->branchB, 'tec-b@example.test'))->get($url)->assertForbidden();
        $this->actingAs($this->user(UserRole::TECNICO, $this->branchA, 'tec-a@example.test'))->get($url)->assertOk();
    }

    // --- Recibo de pago ----------------------------------------------------------------------

    public function test_recibo_pide_cobro_y_sucursal(): void
    {
        $study = $this->study($this->branchA);
        $cajera = $this->user(UserRole::RECEPCION, $this->branchA, 'caja@example.test');
        $payment = Payment::create([
            'branch_id' => $this->branchA, 'collected_by' => $cajera->id,
            'payment_method' => PaymentMethod::EFECTIVO->value,
            'subtotal' => 100, 'tax' => 16, 'discount_amount' => 0, 'total' => 116,
        ]);
        $payment->studies()->attach($study->id);
        $url = route('payments.receipt', ['id' => $payment->id], false);

        $this->actingAs($this->user(UserRole::TECNICO, $this->branchA, 'tec@example.test'))->get($url)->assertForbidden();
        $this->actingAs($this->user(UserRole::RECEPCION, $this->branchB, 'rec-b@example.test'))->get($url)->assertNotFound();
        $this->assertNull($payment->fresh()->receipt_folio, 'Abrir el recibo sin permiso no debe asignar folio.');
        $this->actingAs($cajera)->get($url)->assertOk();
    }

    // --- Autocompletados y captura con IA ----------------------------------------------------

    public function test_autocompletados_y_captura_ia_piden_su_pantalla(): void
    {
        $this->study($this->branchA);
        $tecnico = $this->user(UserRole::TECNICO, $this->branchA, 'tec@example.test');

        $this->actingAs($tecnico)->getJson('/patients/autocomplete?q=Paciente')->assertForbidden();
        $this->actingAs($tecnico)->getJson('/doctors/autocomplete?q=Dr')->assertForbidden();
        $this->actingAs($tecnico)->postJson('/patients/scan-id', [])->assertForbidden();

        $this->actingAs($this->user(UserRole::RECEPCION, $this->branchA, 'rec@example.test'))
            ->getJson('/patients/autocomplete?q=Paciente')->assertOk();
        $this->actingAs($this->user(UserRole::MEDICO, $this->branchA, 'med@example.test'))
            ->getJson('/patients/autocomplete?q=Paciente')->assertOk(); // Agenda
    }

    // --- Tablero: qué viaja al navegador ----------------------------------------------------

    public function test_tablero_sin_kpis_no_manda_montos_ni_pacientes(): void
    {
        $this->study($this->branchA);

        $this->actingAs($this->user(UserRole::TECNICO, $this->branchA, 'tec@example.test'))
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('showKpis', false)
                ->where('kpis', null)
                ->where('branchStats', [])
                ->where('ingresosSerie', [])
                ->where('recentPatients', [])
                ->where('recentStudies', [])
                ->etc());
    }

    public function test_tablero_manda_solo_columnas_necesarias_del_paciente_y_su_sucursal(): void
    {
        $this->study($this->branchA);
        $this->study($this->branchB);

        $this->actingAs($this->user(UserRole::RECEPCION, $this->branchA, 'rec@example.test'))
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('recentPatients', 2)
                ->missing('recentPatients.0.email')
                ->missing('recentPatients.0.phone_primary')
                ->missing('recentPatients.0.birth_date')
                ->has('recentStudies', 1)
                ->where('recentStudies.0.branch_id', $this->branchA)
                ->missing('recentStudies.0.costs')
                ->etc());
    }

    public function test_admin_con_kpis_ve_recaudacion_por_sucursal_agrupada(): void
    {
        $this->study($this->branchA);
        $this->study($this->branchB);

        $this->actingAs($this->user(UserRole::ADMIN, null, 'admin@example.test'))
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('showKpis', true)
                ->has('kpis')
                ->has('branchStats', 2)
                ->where('branchStats.0.studies_count', 1)
                ->where('branchStats.1.studies_count', 1)
                ->etc());
    }
}
