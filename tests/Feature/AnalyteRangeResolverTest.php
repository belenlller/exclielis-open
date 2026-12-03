<?php

namespace Tests\Feature;

use App\Enums\ResultFlag;
use App\Models\Analyte;
use App\Models\LabArea;
use App\Models\ReferenceRange;
use App\Models\StudyType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * `Analyte::resolveRangeFor()` / `flagFor()`: el resolver
 * determinista que elige EL rango único de referencia y deriva la bandera en tiempo
 * de reporte. Cierra dos huecos del scope `applicableTo`:
 *   1. cuando varios candidatos aplican (sexo-específico + neutro sobre la misma
 *      banda), se elige el más específico de forma determinista;
 *   2. la VIGENCIA (`effective_from`/`effective_to`) ahora se filtra de verdad — un
 *      rango retirado no vuelve a acotar.
 * Y fija el comportamiento honesto: sin rango aplicable, `flagFor` devuelve `null`
 * (bandera desconocida), no NORMAL fabricado.
 */
class AnalyteRangeResolverTest extends TestCase
{
    use RefreshDatabase;

    /** Crea un analito mínimo colgado de un study_type real (datos de catálogo, sin PHI). */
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

    private function addRange(Analyte $a, array $attrs): ReferenceRange
    {
        return $a->referenceRanges()->create(array_merge([
            'sex' => 'any', 'unit_ucum' => 'g/dL', 'active' => true,
        ], $attrs));
    }

    public function test_prefiere_el_rango_sexo_especifico_sobre_el_neutro(): void
    {
        $a = $this->makeAnalyte();
        // Neutro y sexo-específico cubren la MISMA banda de edad adulta.
        $this->addRange($a, ['sex' => 'any', 'low' => 12.0, 'high' => 18.0, 'age_min_days' => 6570]);
        $especifico = $this->addRange($a, ['sex' => 'M', 'low' => 13.5, 'high' => 17.5, 'age_min_days' => 6570]);

        $resuelto = $a->resolveRangeFor('M', 11000);

        $this->assertNotNull($resuelto);
        $this->assertSame($especifico->id, $resuelto->id, 'Gana el rango del sexo del paciente, no el neutro.');
        // Y la bandera se deriva contra ESE rango: 13.0 < 13.5 → BAJO (sería NORMAL con el neutro).
        $this->assertSame(ResultFlag::LOW, $a->flagFor(13.0, 'M', 11000), 'Hb 13.0 es baja contra el rango masculino resuelto.');
    }

    public function test_prefiere_la_banda_de_edad_mas_estrecha(): void
    {
        $a = $this->makeAnalyte();
        // Dos rangos neutros que solapan la edad muestreada; gana el de banda más estrecha.
        $ancho = $this->addRange($a, ['sex' => 'any', 'low' => 10.0, 'high' => 20.0, 'age_min_days' => 0, 'age_max_days' => 6000]);
        $estrecho = $this->addRange($a, ['sex' => 'any', 'low' => 11.0, 'high' => 14.0, 'age_min_days' => 100, 'age_max_days' => 400]);

        $resuelto = $a->resolveRangeFor('any', 200);

        $this->assertSame($estrecho->id, $resuelto->id, 'La banda más adaptada a la edad gana.');
        $this->assertNotSame($ancho->id, $resuelto->id);
    }

    public function test_ignora_el_rango_fuera_de_vigencia(): void
    {
        $a = $this->makeAnalyte();
        // Rango retirado en el pasado + rango vigente para la misma banda.
        $retirado = $this->addRange($a, ['sex' => 'any', 'low' => 1.0, 'high' => 2.0, 'age_min_days' => 6570, 'effective_to' => '2020-01-01']);
        $vigente = $this->addRange($a, ['sex' => 'any', 'low' => 12.0, 'high' => 18.0, 'age_min_days' => 6570, 'effective_from' => '2020-01-02']);

        $resuelto = $a->resolveRangeFor('any', 11000);

        $this->assertSame($vigente->id, $resuelto->id, 'El rango retirado (effective_to pasado) no se elige.');
        // Contra el retirado 15.0 sería ALTO; contra el vigente es NORMAL.
        $this->assertSame(ResultFlag::NORMAL, $a->flagFor(15.0, 'any', 11000));
    }

    public function test_flag_for_es_null_sin_rango_aplicable(): void
    {
        $a = $this->makeAnalyte();
        // Solo rango de adulto; un lactante no tiene banda aplicable.
        $this->addRange($a, ['sex' => 'any', 'low' => 12.0, 'high' => 18.0, 'age_min_days' => 6570]);

        $this->assertNull($a->resolveRangeFor('any', 200), 'Sin banda pediátrica no hay rango que resolver.');
        $this->assertNull($a->flagFor(9.0, 'any', 200), 'Sin rango, la bandera es desconocida (null), no NORMAL fabricado.');
    }
}
