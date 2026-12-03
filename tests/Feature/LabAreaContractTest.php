<?php

namespace Tests\Feature;

use App\Models\LabArea;
use App\Models\StudyType;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * "Modalidad" (RIS de origen) pasa a ser "Área de laboratorio".
 *
 * Ancla el contrato del corte para que un refactor futuro no lo revierta en
 * silencio:
 *  1. El esquema expone `lab_areas` y `study_types.lab_area_id` (y NO los de imagen).
 *  2. La FK del catálogo es `restrictOnDelete`:
 *     un área con estudios NO se puede borrar.
 *  3. La relación Eloquent en ambos sentidos responde.
 */
class LabAreaContractTest extends TestCase
{
    use RefreshDatabase;

    public function test_el_esquema_usa_areas_de_laboratorio_y_no_modalidades_de_imagen(): void
    {
        $this->assertTrue(Schema::hasTable('lab_areas'), 'Falta la tabla lab_areas.');
        $this->assertFalse(Schema::hasTable('modalities'), 'La tabla modalities de imagen sigue viva.');

        $this->assertTrue(
            Schema::hasColumn('study_types', 'lab_area_id'),
            'study_types debe agrupar por lab_area_id.'
        );
        $this->assertFalse(
            Schema::hasColumn('study_types', 'modality_id'),
            'study_types conserva la FK modality_id de imagen.'
        );
    }

    public function test_la_relacion_responde_en_ambos_sentidos(): void
    {
        $area = LabArea::create(['name' => 'Hematología', 'code' => 'HEM']);
        $tipo = StudyType::create([
            'lab_area_id' => $area->id,
            'name' => 'Biometría Hemática Completa',
            'is_interpretable' => true,
            'active' => true,
        ]);

        $this->assertSame($area->id, $tipo->fresh()->labArea->id);
        $this->assertTrue($area->studyTypes->contains($tipo));
    }

    public function test_no_se_puede_borrar_un_area_con_estudios_asociados(): void
    {
        // sqlite no aplica FKs salvo que se habiliten explícitamente.
        DB::statement('PRAGMA foreign_keys = ON');

        $area = LabArea::create(['name' => 'Química Clínica', 'code' => 'QUI']);
        StudyType::create([
            'lab_area_id' => $area->id,
            'name' => 'Glucosa en Ayuno',
            'is_interpretable' => true,
            'active' => true,
        ]);

        // restrictOnDelete: el catálogo protege la integridad referencial.
        $this->expectException(QueryException::class);
        $area->delete();
    }
}
