<?php

namespace Tests\Feature;

use App\Models\Analyte;
use App\Models\LabArea;
use App\Models\ReferenceRange;
use App\Models\StudyType;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Ancla el contrato del catálogo de analitos y rangos de
 * referencia para que un refactor futuro no lo degrade en silencio:
 *  1. El esquema expone `analytes` (con LOINC/UCUM) y `reference_ranges` (edad/sexo,
 *     low/high, vigencia).
 *  2. Ambas FKs a catálogo son `restrictOnDelete`: un catálogo en uso no se borra.
 *  3. Las relaciones Eloquent responden y el scope de rango aplicable filtra bien.
 */
class AnalyteCatalogContractTest extends TestCase
{
    use RefreshDatabase;

    public function test_el_esquema_expone_analitos_con_loinc_ucum_y_rangos(): void
    {
        $this->assertTrue(Schema::hasTable('analytes'), 'Falta la tabla analytes.');
        $this->assertTrue(Schema::hasTable('reference_ranges'), 'Falta la tabla reference_ranges.');

        foreach (['study_type_id', 'name', 'loinc_code', 'unit_ucum'] as $col) {
            $this->assertTrue(
                Schema::hasColumn('analytes', $col),
                "analytes debe tener la columna $col."
            );
        }
        foreach (['analyte_id', 'sex', 'age_min_days', 'age_max_days', 'low', 'high', 'effective_from', 'effective_to'] as $col) {
            $this->assertTrue(
                Schema::hasColumn('reference_ranges', $col),
                "reference_ranges debe tener la columna $col."
            );
        }
    }

    public function test_las_relaciones_responden_en_ambos_sentidos(): void
    {
        $analyte = $this->makeAnalyte();
        $range = ReferenceRange::create([
            'analyte_id' => $analyte->id,
            'sex' => 'any',
            'age_min_days' => 6570, // ~18 años
            'age_max_days' => null,
            'low' => 4.0,
            'high' => 5.5,
            'unit_ucum' => '10*12/L',
        ]);

        $this->assertSame($analyte->id, $range->fresh()->analyte->id);
        $this->assertTrue($analyte->referenceRanges->contains($range));
        $this->assertSame($analyte->studyType->id, $analyte->fresh()->studyType->id);
    }

    public function test_no_se_puede_borrar_un_tipo_de_estudio_con_analitos(): void
    {
        DB::statement('PRAGMA foreign_keys = ON');
        $analyte = $this->makeAnalyte();

        $this->expectException(QueryException::class);
        $analyte->studyType->delete();
    }

    public function test_no_se_puede_borrar_un_analito_con_rangos(): void
    {
        DB::statement('PRAGMA foreign_keys = ON');
        $analyte = $this->makeAnalyte();
        ReferenceRange::create([
            'analyte_id' => $analyte->id,
            'sex' => 'any',
            'low' => 1,
            'high' => 2,
        ]);

        $this->expectException(QueryException::class);
        $analyte->delete();
    }

    public function test_el_scope_de_rango_aplicable_filtra_por_edad_y_sexo(): void
    {
        $analyte = $this->makeAnalyte();
        // Rango pediátrico neutro y rango adulto masculino.
        ReferenceRange::create(['analyte_id' => $analyte->id, 'sex' => 'any', 'age_min_days' => 0, 'age_max_days' => 6569, 'low' => 3.5, 'high' => 5.0]);
        ReferenceRange::create(['analyte_id' => $analyte->id, 'sex' => 'M', 'age_min_days' => 6570, 'age_max_days' => null, 'low' => 4.5, 'high' => 6.0]);

        // Varón adulto (~30 años): aplica solo el rango masculino adulto.
        $adulto = ReferenceRange::query()->where('analyte_id', $analyte->id)->applicableTo('M', 11000)->get();
        $this->assertCount(1, $adulto);
        $this->assertSame('M', $adulto->first()->sex);

        // Niña (~5 años): aplica el rango pediátrico neutro.
        $nina = ReferenceRange::query()->where('analyte_id', $analyte->id)->applicableTo('F', 1825)->get();
        $this->assertCount(1, $nina);
        $this->assertSame('any', $nina->first()->sex);
    }

    private function makeAnalyte(): Analyte
    {
        $area = LabArea::create(['name' => 'Hematología', 'code' => 'HEM']);
        $type = StudyType::create([
            'lab_area_id' => $area->id,
            'name' => 'Biometría Hemática Completa',
            'is_interpretable' => true,
            'active' => true,
        ]);

        return Analyte::create([
            'study_type_id' => $type->id,
            'name' => 'Eritrocitos',
            'loinc_code' => '789-8',
            'unit_ucum' => '10*12/L',
        ]);
    }
}
