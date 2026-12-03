<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Analyte;
use App\Models\Patient;
use App\Models\Result;
use App\Models\Study;
use App\Models\StudyType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Vista de captura `GET /studies/{study}/results`.
 *
 * Fija el contrato del JSON ligero que alimentará la UI de captura:
 *   1. autorización por rol vía gate `capturar-resultado` (técnico SÍ, recepción NO);
 *   2. lista SOLO los analitos realmente ordenados en el estudio (integridad);
 *   3. la bandera fuera-de-rango viene DERIVADA en lectura y PINTADA server-side:
 *      label/symbol/color resueltos en el backend, sin duplicar el mapa en Vue;
 *   4. un analito sin resultado vigente reporta `result: null` (no fabrica NORMAL);
 *   5. un valor numérico sin rango aplicable reporta bandera DESCONOCIDA (color slate),
 *      no un NORMAL fabricado (honestidad clínica).
 */
class ResultCaptureViewTest extends TestCase
{
    use RefreshDatabase;

    /** Analito de hemoglobina con rango masculino adulto [13.5, 17.5]. */
    private function makeAnalyte(): Analyte
    {
        $area = \App\Models\LabArea::create(['name' => 'Hematología', 'code' => 'HEM']);
        $studyType = StudyType::create([
            'lab_area_id' => $area->id, 'name' => 'Biometría Hemática Completa',
            'is_interpretable' => true, 'active' => true,
        ]);

        $analyte = Analyte::create([
            'study_type_id' => $studyType->id, 'name' => 'Hemoglobina',
            'loinc_code' => '718-7', 'unit_ucum' => 'g/dL', 'decimals' => 1, 'active' => true,
        ]);

        $analyte->referenceRanges()->create([
            'sex' => 'M', 'unit_ucum' => 'g/dL', 'low' => 13.5, 'high' => 17.5,
            'age_min_days' => 6570, 'active' => true,
        ]);

        return $analyte;
    }

    private function makeStudyWithType(Patient $patient, StudyType $studyType): Study
    {
        $branchId = DB::table('branches')->insertGetId(['name' => 'Sucursal Prueba']);
        $payerId = DB::table('payers')->insertGetId(['name' => 'Particular', 'active' => true]);

        $study = Study::create([
            'patient_id' => $patient->id, 'branch_id' => $branchId,
            'payer_id' => $payerId, 'study_date' => now(),
        ]);
        $study->studyTypes()->attach($studyType->id);

        return $study;
    }

    private function patient(array $attrs = []): Patient
    {
        return Patient::create(array_merge([
            'first_name' => 'Ana', 'paternal_last_name' => 'Prueba',
            'gender' => 'Masculino', 'birth_date' => '1990-01-01',
            'municipality' => 'CHIHUAHUA', 'phone_primary' => '6140000000',
        ], $attrs));
    }

    private function user(UserRole $role, string $email): User
    {
        return User::create([
            'name' => 'U '.$email, 'email' => $email,
            'password' => bcrypt('x'), 'role' => $role, 'active' => true,
        ]);
    }

    public function test_recepcion_no_puede_ver_la_vista_de_captura(): void
    {
        $analyte = $this->makeAnalyte();
        $study = $this->makeStudyWithType($this->patient(), $analyte->studyType);
        $recepcion = $this->user(UserRole::RECEPCION, 'rec@lis.test');

        $this->actingAs($recepcion)
            ->getJson("/studies/{$study->id}/results")
            ->assertForbidden();
    }

    public function test_lista_analitos_ordenados_con_bandera_pintada_server_side(): void
    {
        $analyte = $this->makeAnalyte();
        $patient = $this->patient();
        $study = $this->makeStudyWithType($patient, $analyte->studyType);
        $tecnico = $this->user(UserRole::TECNICO, 'tec@lis.test');

        // Valor 13.0 < low 13.5 → BAJO.
        Result::recordForStudy($study, $analyte->id, [
            'value_num' => 13.0, 'unit_ucum' => 'g/dL',
        ], $tecnico);

        $response = $this->actingAs($tecnico)->getJson("/studies/{$study->id}/results");

        $response->assertOk();
        $response->assertJsonPath('study.id', $study->id);
        $response->assertJsonPath('study.patient.name', $patient->full_name);
        $response->assertJsonPath('analytes.0.analyte_id', $analyte->id);
        $response->assertJsonPath('analytes.0.name', 'Hemoglobina');
        $response->assertJsonPath('analytes.0.loinc_code', '718-7');
        $response->assertJsonPath('analytes.0.result.version', 1);
        $response->assertJsonPath('analytes.0.result.entered_by', $tecnico->name);
        // Bandera derivada y pintada en el backend: valor + etiqueta + color.
        $response->assertJsonPath('analytes.0.result.flag.value', 'low');
        $response->assertJsonPath('analytes.0.result.flag.label', 'Bajo');
        $response->assertJsonPath('analytes.0.result.flag.symbol', 'L');
        $response->assertJsonPath('analytes.0.result.flag.color', 'amber');
        $response->assertJsonPath('analytes.0.result.flag.out_of_range', true);
    }

    public function test_analito_sin_resultado_reporta_result_null(): void
    {
        $analyte = $this->makeAnalyte();
        $study = $this->makeStudyWithType($this->patient(), $analyte->studyType);
        $tecnico = $this->user(UserRole::TECNICO, 'tec@lis.test');

        $response = $this->actingAs($tecnico)->getJson("/studies/{$study->id}/results");

        $response->assertOk();
        $response->assertJsonCount(1, 'analytes');
        $response->assertJsonPath('analytes.0.result', null);
    }

    public function test_valor_sin_rango_aplicable_reporta_bandera_desconocida_slate(): void
    {
        // Analito SIN rangos de referencia: la bandera es desconocida, no NORMAL fabricado.
        $area = \App\Models\LabArea::create(['name' => 'Química', 'code' => 'QUI']);
        $studyType = StudyType::create([
            'lab_area_id' => $area->id, 'name' => 'Química Sanguínea',
            'is_interpretable' => true, 'active' => true,
        ]);
        $analyte = Analyte::create([
            'study_type_id' => $studyType->id, 'name' => 'Glucosa',
            'loinc_code' => '2345-7', 'unit_ucum' => 'mg/dL', 'decimals' => 0, 'active' => true,
        ]);
        $patient = $this->patient();
        $study = $this->makeStudyWithType($patient, $studyType);
        $tecnico = $this->user(UserRole::TECNICO, 'tec@lis.test');

        Result::recordForStudy($study, $analyte->id, [
            'value_num' => 95.0, 'unit_ucum' => 'mg/dL',
        ], $tecnico);

        $response = $this->actingAs($tecnico)->getJson("/studies/{$study->id}/results");

        $response->assertOk();
        // Bandera DESCONOCIDA: color slate, sin fabricar NORMAL (honestidad clínica).
        $response->assertJsonPath('analytes.0.result.flag.value', null);
        $response->assertJsonPath('analytes.0.result.flag.color', 'slate');
        $response->assertJsonPath('analytes.0.result.flag.label', 'Sin referencia');
        $response->assertJsonPath('analytes.0.result.flag.out_of_range', false);
    }
}
