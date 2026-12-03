<?php

namespace Tests\Feature;

use App\Enums\StudyStatus;
use App\Models\Analyte;
use App\Models\LabArea;
use App\Models\Patient;
use App\Models\Result;
use App\Models\Study;
use App\Models\StudyType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * HOJA DE RESULTADOS DE ANALITO por el PORTAL del paciente.
 *
 * Fija el contrato de la ENTREGA al paciente por el portal (no solo el impreso de staff):
 *   1. el paciente DUEÑO (sesión de portal) descarga la hoja de un estudio ENTREGABLE;
 *   2. NO se filtran resultados de un estudio en proceso (gate de estado, verdad #5) —
 *      la compuerta de validación conservadora mientras el rol validador no exista;
 *   3. sin IDOR: un paciente ajeno / sin sesión no accede a la hoja de otro (403);
 *   4. un estudio sin resultado vigente no entrega hoja (404);
 *   5. el acceso a PHI queda sellado en `audit_log` (append-only).
 */
class PortalAnalyteResultsTest extends TestCase
{
    use RefreshDatabase;

    private function makeAnalyte(): Analyte
    {
        $area = LabArea::create(['name' => 'Hematología', 'code' => 'HEM']);
        $studyType = StudyType::create([
            'lab_area_id' => $area->id, 'name' => 'Biometría Hemática Completa',
            'is_interpretable' => true, 'active' => true,
        ]);

        return Analyte::create([
            'study_type_id' => $studyType->id, 'name' => 'Hemoglobina',
            'loinc_code' => '718-7', 'unit_ucum' => 'g/dL', 'decimals' => 1, 'active' => true,
        ]);
    }

    private function patient(array $attrs = []): Patient
    {
        return Patient::create(array_merge([
            'first_name' => 'Ana', 'paternal_last_name' => 'Prueba',
            'gender' => 'Masculino', 'birth_date' => '1990-01-01',
            'municipality' => 'CHIHUAHUA', 'phone_primary' => '6140000000',
        ], $attrs));
    }

    private function makeStudy(Patient $patient, StudyType $studyType, StudyStatus $status): Study
    {
        $branchId = DB::table('branches')->insertGetId(['name' => 'Sucursal Prueba']);
        $payerId = DB::table('payers')->insertGetId(['name' => 'Particular', 'active' => true]);

        $study = Study::create([
            'patient_id' => $patient->id, 'branch_id' => $branchId,
            'payer_id' => $payerId, 'study_date' => now(), 'status' => $status,
        ]);
        $study->studyTypes()->attach($studyType->id);

        return $study;
    }

    private function withResult(Study $study, Analyte $analyte): void
    {
        Result::recordForStudy($study, $analyte->id, [
            'value_num' => 14.0, 'unit_ucum' => $analyte->unit_ucum,
        ]);
    }

    public function test_paciente_dueno_descarga_la_hoja_de_estudio_entregable(): void
    {
        $analyte = $this->makeAnalyte();
        $patient = $this->patient();
        $study = $this->makeStudy($patient, $analyte->studyType, StudyStatus::PARA_ENTREGA);
        $this->withResult($study, $analyte);

        $response = $this->withSession(['patient_auth_id' => $patient->id])
            ->get("/resultados/analitos/{$study->id}/pdf");

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');

        $this->assertDatabaseHas('audit_log', [
            'action' => 'ANALYTE_RESULT_SHEET_PDF',
            'study_id' => $study->id,
            'patient_id' => $patient->id,
            'model_type' => Study::class,
            'user_id' => null, // acceso del paciente por el portal (sin sesión de staff)
        ]);
    }

    public function test_no_expone_analitos_de_estudio_en_proceso(): void
    {
        $analyte = $this->makeAnalyte();
        $patient = $this->patient();
        // EN_PROCESO no es entregable: el gate de validación conservador lo oculta al paciente.
        $study = $this->makeStudy($patient, $analyte->studyType, StudyStatus::EN_PROCESO);
        $this->withResult($study, $analyte);

        $this->withSession(['patient_auth_id' => $patient->id])
            ->get("/resultados/analitos/{$study->id}/pdf")
            ->assertNotFound();
    }

    public function test_paciente_ajeno_no_puede_ver_la_hoja_de_otro(): void
    {
        $analyte = $this->makeAnalyte();
        $owner = $this->patient(['first_name' => 'Dueño']);
        $intruso = $this->patient(['first_name' => 'Intruso', 'phone_primary' => '6141111111']);
        $study = $this->makeStudy($owner, $analyte->studyType, StudyStatus::PARA_ENTREGA);
        $this->withResult($study, $analyte);

        // Sesión de OTRO paciente → 403 (sin IDOR).
        $this->withSession(['patient_auth_id' => $intruso->id])
            ->get("/resultados/analitos/{$study->id}/pdf")
            ->assertForbidden();

        // Sin sesión de portal ni de staff → 403.
        $this->get("/resultados/analitos/{$study->id}/pdf")->assertForbidden();
    }

    public function test_estudio_entregable_sin_resultado_no_entrega_hoja(): void
    {
        $analyte = $this->makeAnalyte();
        $patient = $this->patient();
        $study = $this->makeStudy($patient, $analyte->studyType, StudyStatus::APROBADO);
        // Sin resultado capturado → nada que entregar (404).

        $this->withSession(['patient_auth_id' => $patient->id])
            ->get("/resultados/analitos/{$study->id}/pdf")
            ->assertNotFound();
    }
}
