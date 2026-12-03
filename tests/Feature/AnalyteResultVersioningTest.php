<?php

namespace Tests\Feature;

use App\Enums\ResultFlag;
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
 * `Result` con versionado inmutable + bandera derivada.
 *
 * Fija dos verdades:
 *   1. corregir un valor NO edita la fila previa: crea una versión nueva y sella la
 *      anterior (`is_current = NULL`, no `false`) (NOM-004);
 *   2. la bandera fuera-de-rango se DERIVA en lectura con el sexo/edad capturados al
 *      momento del resultado, nunca se cachea; sin rango o sin valor numérico → null.
 */
class AnalyteResultVersioningTest extends TestCase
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

    /** Grafo mínimo branch → payer → patient → study (sin PHI real). */
    private function makeStudy(): Study
    {
        $branchId = DB::table('branches')->insertGetId(['name' => 'Sucursal Prueba']);
        $payerId = DB::table('payers')->insertGetId(['name' => 'Particular', 'active' => true]);

        $patient = Patient::create([
            'first_name' => 'Ana', 'paternal_last_name' => 'Prueba',
            'birth_date' => '1990-01-01', 'municipality' => 'CHIHUAHUA',
            'phone_primary' => '6140000000',
        ]);

        return Study::create([
            'patient_id' => $patient->id, 'branch_id' => $branchId,
            'payer_id' => $payerId, 'study_date' => now(),
        ]);
    }

    public function test_corregir_un_resultado_crea_version_nueva_y_sella_la_previa(): void
    {
        $study = $this->makeStudy();
        $analyte = $this->makeAnalyte();

        $v1 = Result::record($study->id, $analyte->id, [
            'value_num' => 14.0, 'unit_ucum' => 'g/dL', 'sex' => 'any', 'age_days' => 11000,
        ]);

        $this->assertSame(1, $v1->version);
        $this->assertTrue($v1->is_current);

        // Corrección del valor: NO se edita la fila previa, se crea otra versión.
        $v2 = Result::record($study->id, $analyte->id, [
            'value_num' => 15.2, 'unit_ucum' => 'g/dL', 'sex' => 'any', 'age_days' => 11000,
        ]);

        $this->assertSame(2, $v2->version);
        $this->assertTrue($v2->is_current);

        // La versión previa quedó sellada con is_current = NULL (no false) y su valor intacto.
        $v1Fresh = $v1->fresh();
        $this->assertNull($v1Fresh->is_current, 'La versión vieja se sella con NULL, no false (unicidad MariaDB).');
        $this->assertSame('14.000000', $v1Fresh->value_num, 'El valor previo NO se edita en sitio (NOM-004).');

        // Solo una versión vigente por (estudio, analito).
        $this->assertSame(1, Result::where('study_id', $study->id)
            ->where('analyte_id', $analyte->id)->current()->count());
        // El historial completo sobrevive: dos filas.
        $this->assertSame(2, Result::where('study_id', $study->id)
            ->where('analyte_id', $analyte->id)->count());
    }

    public function test_la_bandera_se_deriva_del_rango_resuelto_y_no_se_cachea(): void
    {
        $study = $this->makeStudy();
        $analyte = $this->makeAnalyte();
        // Rango masculino adulto: [13.5, 17.5].
        $analyte->referenceRanges()->create([
            'sex' => 'M', 'unit_ucum' => 'g/dL', 'low' => 13.5, 'high' => 17.5,
            'age_min_days' => 6570, 'active' => true,
        ]);

        $result = Result::record($study->id, $analyte->id, [
            'value_num' => 13.0, 'unit_ucum' => 'g/dL', 'sex' => 'M', 'age_days' => 11000,
        ]);

        // 13.0 < 13.5 → BAJO, derivado (no hay columna de flag en la fila).
        $this->assertSame(ResultFlag::LOW, $result->flag());

        // Un valor en rango deriva NORMAL; uno alto, ALTO — mismo registro, sin cachear.
        $normal = Result::record($study->id, $analyte->id, [
            'value_num' => 15.0, 'unit_ucum' => 'g/dL', 'sex' => 'M', 'age_days' => 11000,
        ]);
        $this->assertSame(ResultFlag::NORMAL, $normal->flag());

        $alto = Result::record($study->id, $analyte->id, [
            'value_num' => 18.0, 'unit_ucum' => 'g/dL', 'sex' => 'M', 'age_days' => 11000,
        ]);
        $this->assertSame(ResultFlag::HIGH, $alto->flag());
    }

    public function test_flag_es_null_sin_valor_numerico_o_sin_rango_aplicable(): void
    {
        $study = $this->makeStudy();
        $analyte = $this->makeAnalyte();
        // Solo rango adulto: un lactante no tiene banda aplicable.
        $analyte->referenceRanges()->create([
            'sex' => 'any', 'unit_ucum' => 'g/dL', 'low' => 12.0, 'high' => 18.0,
            'age_min_days' => 6570, 'active' => true,
        ]);

        // Resultado cualitativo (sin valor numérico): bandera desconocida.
        $cualitativo = Result::record($study->id, $analyte->id, [
            'value_text' => 'Muestra insuficiente', 'sex' => 'any', 'age_days' => 11000,
        ]);
        $this->assertNull($cualitativo->flag(), 'Sin valor numérico no hay bandera.');

        // Numérico pero sin banda pediátrica: null honesto (no NORMAL fabricado).
        $sinBanda = Result::record($study->id, $analyte->id, [
            'value_num' => 9.0, 'sex' => 'any', 'age_days' => 200,
        ]);
        $this->assertNull($sinBanda->flag(), 'Sin rango aplicable la bandera es null, no NORMAL.');
    }
}
