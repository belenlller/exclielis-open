<?php

namespace Tests\Feature;

use App\Enums\StudyStatus;
use App\Enums\UserRole;
use App\Models\Analyte;
use App\Models\Interpretation;
use App\Models\LabArea;
use App\Models\Patient;
use App\Models\Result;
use App\Models\ResultToken;
use App\Models\Study;
use App\Models\StudyType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * El portal del paciente `/resultados*` no deja cachear ni indexar PHI.
 *
 * Se comprueba en el dashboard, en los dos PDF (hoja de analitos e interpretación), en el canje
 * del token y en las redirecciones de error. Si se quita `portal.secure` del grupo de rutas o su alias en
 * `bootstrap/app.php`, estos tests fallan (mutación). También fija que `SecurityHeaders`
 * no pisa `Referrer-Policy: no-referrer` y sigue emitiendo nosniff/DENY.
 */
class PortalSecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    private function assertPortalHeaders(TestResponse $response): void
    {
        // Symfony reordena las directivas de Cache-Control: se comprueban una por una.
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'), 'Cache-Control sin no-store');
        $this->assertTrue($response->headers->hasCacheControlDirective('private'), 'Cache-Control sin private');
        $this->assertSame('0', $response->headers->getCacheControlDirective('max-age'), 'Cache-Control sin max-age=0');
        $response->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive, nosnippet');
        $response->assertHeader('Referrer-Policy', 'no-referrer');
        // Las del grupo `web` siguen presentes.
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'DENY');
    }

    private function patient(): Patient
    {
        return Patient::create([
            'first_name' => 'Ana', 'paternal_last_name' => 'Prueba',
            'gender' => 'Masculino', 'birth_date' => '1990-01-01',
            'municipality' => 'CHIHUAHUA', 'phone_primary' => '6140000000',
        ]);
    }

    /** Estudio ENTREGABLE con un resultado vigente de analito (misma preparación que PortalAnalyteResultsTest). */
    private function deliverableStudyWithResult(Patient $patient): Study
    {
        $area = LabArea::create(['name' => 'Hematología', 'code' => 'HEM']);
        $studyType = StudyType::create([
            'lab_area_id' => $area->id, 'name' => 'Biometría Hemática Completa',
            'is_interpretable' => true, 'active' => true,
        ]);
        $analyte = Analyte::create([
            'study_type_id' => $studyType->id, 'name' => 'Hemoglobina',
            'loinc_code' => '718-7', 'unit_ucum' => 'g/dL', 'decimals' => 1, 'active' => true,
        ]);

        $branchId = DB::table('branches')->insertGetId(['name' => 'Sucursal Prueba']);
        $payerId = DB::table('payers')->insertGetId(['name' => 'Particular', 'active' => true]);

        $study = Study::create([
            'patient_id' => $patient->id, 'branch_id' => $branchId,
            'payer_id' => $payerId, 'study_date' => now(), 'status' => StudyStatus::PARA_ENTREGA,
        ]);
        $study->studyTypes()->attach($studyType->id);

        Result::recordForStudy($study, $analyte->id, [
            'value_num' => 14.0, 'unit_ucum' => $analyte->unit_ucum,
        ]);

        return $study;
    }

    public function test_el_dashboard_con_phi_no_se_cachea_ni_se_indexa(): void
    {
        $patient = $this->patient();
        $this->deliverableStudyWithResult($patient);

        $response = $this->withSession(['patient_auth_id' => $patient->id])
            ->get(route('results.dashboard'));

        $response->assertOk();
        $this->assertPortalHeaders($response);
    }

    public function test_la_hoja_pdf_de_analitos_no_se_cachea_ni_se_indexa(): void
    {
        $patient = $this->patient();
        $study = $this->deliverableStudyWithResult($patient);

        $response = $this->withSession(['patient_auth_id' => $patient->id])
            ->get(route('results.analyte-portal-pdf', ['studyId' => $study->id]));

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
        $this->assertPortalHeaders($response);
    }

    public function test_el_pdf_de_interpretacion_no_se_cachea_ni_se_indexa(): void
    {
        $patient = $this->patient();
        $study = $this->deliverableStudyWithResult($patient);
        $signer = User::create([
            'name' => 'Médica Firmante', 'email' => 'firmante@example.test',
            'password' => bcrypt('x'), 'role' => UserRole::MEDICO, 'active' => true,
        ]);

        // Versión vigente y aprobada: la única que `downloadPdf` acepta servir.
        Interpretation::create([
            'study_id' => $study->id, 'study_type_id' => $study->studyTypes()->first()->id,
            'user_id' => $signer->id, 'text' => 'Valores dentro de referencia.',
            'is_current' => true, 'version' => 1, 'status' => StudyStatus::APROBADO->value,
            'approved_at' => now(), 'approved_by' => $signer->id,
        ]);

        $response = $this->withSession(['patient_auth_id' => $patient->id])
            ->get(route('results.pdf', ['studyId' => $study->id]));

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
        $this->assertPortalHeaders($response);
    }

    public function test_el_canje_del_token_lleva_las_cabeceras_del_portal(): void
    {
        $study = $this->deliverableStudyWithResult($this->patient());
        $token = ResultToken::create([
            'study_id' => $study->id,
            'token' => Str::random(40),
            'expires_at' => now()->addHours(72),
        ]);

        $response = $this->get(route('results.token', ['token' => $token->token]));

        $response->assertRedirect(route('results.dashboard'));
        $this->assertPortalHeaders($response);
    }

    public function test_las_redirecciones_de_error_tambien_llevan_las_cabeceras(): void
    {
        // Token inexistente → vuelve a la entrada del portal con error.
        $invalid = $this->get(route('results.token', ['token' => Str::random(40)]));
        $invalid->assertRedirect(route('results.portal'));
        $this->assertPortalHeaders($invalid);

        // Dashboard sin sesión de paciente → misma redirección.
        $noSession = $this->get(route('results.dashboard'));
        $noSession->assertRedirect(route('results.portal'));
        $this->assertPortalHeaders($noSession);
    }
}
