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
 * La bandera fuera-de-rango de un resultado se DERIVA del
 * rango de referencia aplicable, nunca se cachea ni se hardcodea el límite (verdad
 * de dominio del cobro/interpretación vigente). Este test ancla:
 *  1. `ReferenceRange::classify()` clasifica BAJO/NORMAL/ALTO contra [low, high].
 *  2. Los bordes son inclusivos (low y high cuentan como NORMAL).
 *  3. Un extremo `null` deja ese lado abierto (no acota).
 *  4. La etiqueta y el símbolo del enum salen del backend (fuente de verdad única).
 */
class ReferenceRangeFlagTest extends TestCase
{
    use RefreshDatabase;

    public function test_clasifica_bajo_normal_y_alto_contra_los_limites(): void
    {
        $range = $this->makeRange(4.0, 5.5);

        $this->assertSame(ResultFlag::LOW, $range->classify(3.9), 'Debajo de low es BAJO.');
        $this->assertSame(ResultFlag::NORMAL, $range->classify(4.8), 'En medio es NORMAL.');
        $this->assertSame(ResultFlag::HIGH, $range->classify(5.6), 'Encima de high es ALTO.');
    }

    public function test_los_bordes_son_inclusivos(): void
    {
        $range = $this->makeRange(4.0, 5.5);

        $this->assertSame(ResultFlag::NORMAL, $range->classify(4.0), 'El límite low es NORMAL.');
        $this->assertSame(ResultFlag::NORMAL, $range->classify(5.5), 'El límite high es NORMAL.');
    }

    public function test_un_extremo_null_deja_ese_lado_abierto(): void
    {
        $soloTecho = $this->makeRange(null, 200.0); // p. ej. glucosa ≤ 200
        $this->assertSame(ResultFlag::NORMAL, $soloTecho->classify(1), 'Sin low no hay BAJO posible.');
        $this->assertSame(ResultFlag::HIGH, $soloTecho->classify(250));

        $soloPiso = $this->makeRange(10.0, null);
        $this->assertSame(ResultFlag::NORMAL, $soloPiso->classify(9999), 'Sin high no hay ALTO posible.');
        $this->assertSame(ResultFlag::LOW, $soloPiso->classify(5));
    }

    public function test_la_comparacion_es_numerica_pese_al_cast_decimal(): void
    {
        // `low`/`high` se leen como string por el cast decimal:4; classify castea a
        // float para no comparar lexicográficamente ("9" > "10" sería el bug).
        $range = $this->makeRange(9.0, 10.0);
        $this->assertSame(ResultFlag::NORMAL, $range->classify(9.5));
    }

    public function test_el_enum_expone_etiqueta_y_simbolo_desde_el_backend(): void
    {
        $this->assertSame('Bajo', ResultFlag::LOW->label());
        $this->assertSame('Normal', ResultFlag::NORMAL->label());
        $this->assertSame('Alto', ResultFlag::HIGH->label());

        $this->assertSame('L', ResultFlag::LOW->symbol());
        $this->assertSame('', ResultFlag::NORMAL->symbol());
        $this->assertSame('H', ResultFlag::HIGH->symbol());

        $this->assertTrue(ResultFlag::LOW->isOutOfRange());
        $this->assertTrue(ResultFlag::HIGH->isOutOfRange());
        $this->assertFalse(ResultFlag::NORMAL->isOutOfRange());
    }

    private function makeRange(?float $low, ?float $high): ReferenceRange
    {
        $area = LabArea::create(['name' => 'Química Clínica', 'code' => 'QC']);
        $type = StudyType::create([
            'lab_area_id' => $area->id,
            'name' => 'Química Sanguínea',
            'is_interpretable' => true,
            'active' => true,
        ]);
        $analyte = Analyte::create([
            'study_type_id' => $type->id,
            'name' => 'Glucosa',
            'loinc_code' => '2345-7',
            'unit_ucum' => 'mg/dL',
        ]);

        return ReferenceRange::create([
            'analyte_id' => $analyte->id,
            'sex' => 'any',
            'low' => $low,
            'high' => $high,
            'unit_ucum' => 'mg/dL',
        ]);
    }
}
