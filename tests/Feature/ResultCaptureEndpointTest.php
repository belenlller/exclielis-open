<?php

namespace Tests\Feature;

use App\Enums\ResultFlag;
use App\Enums\StudyStatus;
use App\Enums\UserRole;
use App\Models\Analyte;
use App\Models\AuditLog;
use App\Models\LabArea;
use App\Models\Patient;
use App\Models\Result;
use App\Models\Study;
use App\Models\StudyType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Endpoint HTTP de captura `POST /results`.
 *
 * Fija el contrato de la fina capa HTTP sobre la capa de dominio ya verificada:
 *   1. autorización por rol vía gate `capturar-resultado` (técnico SÍ, recepción NO);
 *   2. la escritura de PHI queda sellada en `audit_log` (append-only);
 *   3. reescribir por el endpoint crea versión NUEVA y sella la previa (verdad #3 / NOM-004);
 *   4. sexo/edad los fija el expediente (no el cliente) → bandera derivada correcta;
 *   5. integridad: capturar un analito ajeno a la orden se rechaza (422).
 */
class ResultCaptureEndpointTest extends TestCase
{
    use RefreshDatabase;

    private function makeAnalyte(): Analyte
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

        // Rango masculino adulto [13.5, 17.5]: un valor de 13.0 sale BAJO.
        $analyte->referenceRanges()->create([
            'sex' => 'M', 'unit_ucum' => 'g/dL', 'low' => 13.5, 'high' => 17.5,
            'age_min_days' => 6570, 'active' => true,
        ]);

        return $analyte;
    }

    /** Estudio con el analito ORDENADO (pivote study_study_type poblado). */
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

    public function test_tecnico_captura_resultado_deriva_flag_y_audita(): void
    {
        $analyte = $this->makeAnalyte();
        $patient = $this->patient();
        $study = $this->makeStudyWithType($patient, $analyte->studyType);
        $tecnico = $this->user(UserRole::TECNICO, 'tec@lis.test');

        $response = $this->actingAs($tecnico)->post('/results', [
            'study_id' => $study->id,
            'analyte_id' => $analyte->id,
            'value_num' => 13.0,
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $result = Result::query()->current()
            ->where('study_id', $study->id)->where('analyte_id', $analyte->id)->firstOrFail();

        // Insumos fijados por el expediente + unidad tomada del catálogo, no del cliente.
        $this->assertSame('M', $result->sex);
        $this->assertSame('g/dL', $result->unit_ucum);
        $this->assertSame($tecnico->id, $result->entered_by);
        // Bandera derivada en lectura, no cacheada.
        $this->assertSame(ResultFlag::LOW, $result->flag());

        // PHI sellada en la bitácora append-only.
        $this->assertDatabaseHas('audit_log', [
            'action' => 'RESULT_CAPTURE',
            'study_id' => $study->id,
            'patient_id' => $patient->id,
            'model_type' => Result::class,
            'model_id' => $result->id,
        ]);
    }

    public function test_recepcion_no_puede_capturar_resultado(): void
    {
        $analyte = $this->makeAnalyte();
        $patient = $this->patient();
        $study = $this->makeStudyWithType($patient, $analyte->studyType);
        $recepcion = $this->user(UserRole::RECEPCION, 'rec@lis.test');

        $this->actingAs($recepcion)->post('/results', [
            'study_id' => $study->id, 'analyte_id' => $analyte->id, 'value_num' => 13.0,
        ])->assertForbidden();

        $this->assertDatabaseCount('results', 0);
    }

    public function test_reescribir_por_endpoint_crea_version_nueva_y_sella_la_previa(): void
    {
        $analyte = $this->makeAnalyte();
        $patient = $this->patient();
        $study = $this->makeStudyWithType($patient, $analyte->studyType);
        $tecnico = $this->user(UserRole::TECNICO, 'tec@lis.test');

        $this->actingAs($tecnico)->post('/results', [
            'study_id' => $study->id, 'analyte_id' => $analyte->id, 'value_num' => 13.0,
        ])->assertRedirect();

        // Corrección: segundo POST del mismo (estudio, analito).
        $this->actingAs($tecnico)->post('/results', [
            'study_id' => $study->id, 'analyte_id' => $analyte->id, 'value_num' => 15.0,
        ])->assertRedirect();

        // Dos filas en historial; una sola vigente (v2, 15.0). La v1 quedó sellada
        // (is_current = NULL, NUNCA false → verdad #3), nunca editada en sitio.
        $this->assertDatabaseCount('results', 2);
        $current = Result::query()->current()
            ->where('study_id', $study->id)->where('analyte_id', $analyte->id)->firstOrFail();
        $this->assertSame(2, $current->version);
        $this->assertSame('15.000000', (string) $current->value_num);

        $v1 = Result::query()->where('study_id', $study->id)
            ->where('analyte_id', $analyte->id)->where('version', 1)->firstOrFail();
        $this->assertNull($v1->is_current, 'La versión previa se sella con NULL, no false.');
        $this->assertSame('13.000000', (string) $v1->value_num, 'El valor previo queda inmutable.');
    }

    public function test_measured_at_futuro_se_rechaza(): void
    {
        // Una fecha de medición futura corrompe el snapshot `age_days` (edad AL MEDIR)
        // del que se deriva la banda de la bandera → bandera histórica no reproducible
        // (rompe el versionado del resultado). El endpoint la rechaza y no escribe PHI ni bitácora.
        $analyte = $this->makeAnalyte();
        $patient = $this->patient();
        $study = $this->makeStudyWithType($patient, $analyte->studyType);
        $tecnico = $this->user(UserRole::TECNICO, 'tec@lis.test');

        $this->actingAs($tecnico)->post('/results', [
            'study_id' => $study->id,
            'analyte_id' => $analyte->id,
            'value_num' => 13.0,
            'measured_at' => now()->addDay()->toDateTimeString(),
        ])->assertSessionHasErrors('measured_at');

        $this->assertDatabaseCount('results', 0);
        $this->assertDatabaseCount('audit_log', 0);
    }

    public function test_measured_at_de_hoy_se_acepta(): void
    {
        // El borde (ahora mismo / hoy) es válido: la cota es `before_or_equal:now`.
        $analyte = $this->makeAnalyte();
        $patient = $this->patient();
        $study = $this->makeStudyWithType($patient, $analyte->studyType);
        $tecnico = $this->user(UserRole::TECNICO, 'tec@lis.test');

        $this->actingAs($tecnico)->post('/results', [
            'study_id' => $study->id,
            'analyte_id' => $analyte->id,
            'value_num' => 13.0,
            'measured_at' => now()->toDateTimeString(),
        ])->assertRedirect();

        $this->assertDatabaseCount('results', 1);
    }

    public function test_estudio_cancelado_no_admite_captura(): void
    {
        // Verdad de dominio #5: un estudio CANCELADO está anulado. Capturar un resultado
        // sobre él desincronizaría el estado de la orden con el del resultado y añadiría
        // PHI a una orden sin efecto → se rechaza sin escribir resultado ni bitácora.
        $analyte = $this->makeAnalyte();
        $patient = $this->patient();
        $study = $this->makeStudyWithType($patient, $analyte->studyType);
        $study->update(['status' => StudyStatus::CANCELADO]);
        $tecnico = $this->user(UserRole::TECNICO, 'tec@lis.test');

        $this->actingAs($tecnico)->post('/results', [
            'study_id' => $study->id, 'analyte_id' => $analyte->id, 'value_num' => 13.0,
        ])->assertSessionHasErrors('study_id');

        $this->assertDatabaseCount('results', 0);
        $this->assertDatabaseCount('audit_log', 0);
    }

    public function test_estudio_activo_si_admite_captura(): void
    {
        // Borde del corte: un estudio NO cancelado (EN_PROCESO) sí acepta la captura.
        $analyte = $this->makeAnalyte();
        $patient = $this->patient();
        $study = $this->makeStudyWithType($patient, $analyte->studyType);
        $study->update(['status' => StudyStatus::EN_PROCESO]);
        $tecnico = $this->user(UserRole::TECNICO, 'tec@lis.test');

        $this->actingAs($tecnico)->post('/results', [
            'study_id' => $study->id, 'analyte_id' => $analyte->id, 'value_num' => 13.0,
        ])->assertRedirect();

        $this->assertDatabaseCount('results', 1);
    }

    public function test_value_num_fuera_de_cota_se_rechaza(): void
    {
        // La columna `results.value_num` es DECIMAL(18,6): un valor por encima de la
        // cota (12 dígitos enteros) desbordaría la columna y en MariaDB reventaría la
        // transacción con un 500 SIN bitácora. El endpoint lo rechaza con un 422 limpio
        // antes de tocar la BD → 0 resultados, 0 audit_log.
        $analyte = $this->makeAnalyte();
        $patient = $this->patient();
        $study = $this->makeStudyWithType($patient, $analyte->studyType);
        $tecnico = $this->user(UserRole::TECNICO, 'tec@lis.test');

        $this->actingAs($tecnico)->post('/results', [
            'study_id' => $study->id,
            'analyte_id' => $analyte->id,
            'value_num' => 1000000000000, // 13 dígitos → desborda DECIMAL(18,6)
        ])->assertSessionHasErrors('value_num');

        $this->assertDatabaseCount('results', 0);
        $this->assertDatabaseCount('audit_log', 0);
    }

    public function test_value_num_en_la_cota_se_acepta(): void
    {
        // El borde exacto de la cota (12 nueves) es válido: `between` es inclusivo y el
        // valor cabe en DECIMAL(18,6). Prueba que la guarda no rechaza valores grandes
        // legítimos, solo el desbordamiento.
        $analyte = $this->makeAnalyte();
        $patient = $this->patient();
        $study = $this->makeStudyWithType($patient, $analyte->studyType);
        $tecnico = $this->user(UserRole::TECNICO, 'tec@lis.test');

        $this->actingAs($tecnico)->post('/results', [
            'study_id' => $study->id,
            'analyte_id' => $analyte->id,
            'value_num' => 999999999999, // borde inclusivo de la cota
        ])->assertRedirect();

        $this->assertDatabaseCount('results', 1);
    }

    public function test_analito_ajeno_a_la_orden_se_rechaza(): void
    {
        // Analito NO ordenado en el estudio → 422, sin escribir resultado.
        $analyte = $this->makeAnalyte();
        $otherArea = LabArea::create(['name' => 'Química', 'code' => 'QUI']);
        $otherType = StudyType::create([
            'lab_area_id' => $otherArea->id, 'name' => 'Química Sanguínea',
            'is_interpretable' => true, 'active' => true,
        ]);
        $patient = $this->patient();
        // El estudio ordena OTRO tipo, no el del analito.
        $study = $this->makeStudyWithType($patient, $otherType);
        $tecnico = $this->user(UserRole::TECNICO, 'tec@lis.test');

        $this->actingAs($tecnico)->post('/results', [
            'study_id' => $study->id, 'analyte_id' => $analyte->id, 'value_num' => 13.0,
        ])->assertSessionHasErrors('analyte_id');

        $this->assertDatabaseCount('results', 0);
        $this->assertDatabaseCount('audit_log', 0);
    }
}
