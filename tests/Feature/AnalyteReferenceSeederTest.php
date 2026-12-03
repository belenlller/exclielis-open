<?php

namespace Tests\Feature;

use App\Enums\ResultFlag;
use App\Models\Analyte;
use App\Models\LabArea;
use App\Models\ReferenceRange;
use App\Models\StudyType;
use Database\Seeders\AnalyteReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * El `AnalyteReferenceSeeder` puebla el catálogo de analitos
 * con LOINC/UCUM y sus rangos de referencia por edad/sexo, de forma idempotente y sin
 * PHI. Este test ancla:
 *  1. Correr el seeder crea analitos con LOINC/UCUM colgados de sus study_types.
 *  2. Es idempotente: correrlo dos veces no duplica analitos ni rangos.
 *  3. Los rangos sembrados alimentan la derivación real: `applicableTo` + `classify()`
 *     marcan fuera-de-rango contra datos de catálogo, no contra límites hardcodeados.
 *  4. El seeder no fabrica el catálogo: si el study_type no existe, lo omite sin fallar.
 *  5. (Corte 4) Rangos PEDIÁTRICOS por banda de edad: un lactante recibe la bandera de
 *     SU banda, y las bandas son contiguas sin solaparse (cada edad → una banda).
 */
class AnalyteReferenceSeederTest extends TestCase
{
    use RefreshDatabase;

    /** Siembra los study_types que el seeder busca por nombre. */
    private function seedStudyTypes(): void
    {
        $hem = LabArea::create(['name' => 'Hematología', 'code' => 'HEM']);
        $qui = LabArea::create(['name' => 'Química Clínica', 'code' => 'QUI']);

        StudyType::create(['lab_area_id' => $hem->id, 'name' => 'Biometría Hemática Completa', 'is_interpretable' => true, 'active' => true]);
        StudyType::create(['lab_area_id' => $qui->id, 'name' => 'Glucosa en Ayuno', 'is_interpretable' => true, 'active' => true]);
        StudyType::create(['lab_area_id' => $qui->id, 'name' => 'Perfil de Lípidos', 'is_interpretable' => true, 'active' => true]);
    }

    public function test_siembra_analitos_con_loinc_y_ucum(): void
    {
        $this->seedStudyTypes();

        (new AnalyteReferenceSeeder())->run();

        $hemoglobina = Analyte::where('name', 'Hemoglobina')->first();
        $this->assertNotNull($hemoglobina, 'Se sembró el analito Hemoglobina.');
        $this->assertSame('718-7', $hemoglobina->loinc_code, 'Porta su código LOINC estándar.');
        $this->assertSame('g/dL', $hemoglobina->unit_ucum, 'Porta su unidad UCUM.');
        $this->assertTrue($hemoglobina->referenceRanges()->exists(), 'Tiene rangos de referencia.');
    }

    public function test_es_idempotente(): void
    {
        $this->seedStudyTypes();

        (new AnalyteReferenceSeeder())->run();
        $analytesTras1 = Analyte::count();
        $rangesTras1 = ReferenceRange::count();

        (new AnalyteReferenceSeeder())->run();

        $this->assertSame($analytesTras1, Analyte::count(), 'Correr de nuevo no duplica analitos.');
        $this->assertSame($rangesTras1, ReferenceRange::count(), 'Correr de nuevo no duplica rangos.');
        $this->assertGreaterThan(0, $analytesTras1, 'Sí sembró algo.');
    }

    public function test_los_rangos_sembrados_derivan_fuera_de_rango_por_sexo(): void
    {
        $this->seedStudyTypes();
        (new AnalyteReferenceSeeder())->run();

        $hemoglobina = Analyte::where('name', 'Hemoglobina')->first();
        $adulto = 30 * 365; // ~30 años en días

        // Rango masculino de Hb: 13.5–17.5. Rango femenino: 12.0–15.5.
        $rangoM = $hemoglobina->referenceRanges()->applicableTo('M', $adulto)->first();
        $rangoF = $hemoglobina->referenceRanges()->applicableTo('F', $adulto)->first();

        $this->assertNotNull($rangoM);
        $this->assertNotNull($rangoF);

        // 13.0 g/dL: BAJO para hombre (< 13.5) pero NORMAL para mujer (≥ 12.0).
        $this->assertSame(ResultFlag::LOW, $rangoM->classify(13.0), 'Hb 13.0 es baja en hombre.');
        $this->assertSame(ResultFlag::NORMAL, $rangoF->classify(13.0), 'Hb 13.0 es normal en mujer.');
    }

    public function test_no_aplica_rango_de_adulto_a_pediatrico(): void
    {
        $this->seedStudyTypes();
        (new AnalyteReferenceSeeder())->run();

        // Glucosa aún NO tiene banda pediátrica sembrada (la semilla curada solo la
        // trae para BH). Un lactante no recibe rango aplicable → no se fabrica bandera con
        // valores de adulto. Comportamiento honesto para analitos sin banda pediátrica.
        $glucosa = Analyte::where('name', 'Glucosa en ayuno')->first();
        $bebe = 200; // 200 días de edad

        $this->assertNotNull($glucosa, 'Glucosa se sembró (con rango de adulto).');
        $this->assertFalse(
            $glucosa->referenceRanges()->applicableTo('any', $bebe)->exists(),
            'Un rango de adulto no aplica a población pediátrica cuando no hay banda pediátrica.'
        );
    }

    public function test_rango_pediatrico_deriva_por_banda_de_edad(): void
    {
        $this->seedStudyTypes();
        (new AnalyteReferenceSeeder())->run();

        $hemoglobina = Analyte::where('name', 'Hemoglobina')->first();
        $lactante = 120; // ~4 meses → banda lactante (31–365 días): Hb 10.0–14.0

        $rango = $hemoglobina->referenceRanges()->applicableTo('any', $lactante)->first();
        $this->assertNotNull($rango, 'El lactante SÍ tiene rango pediátrico aplicable.');

        // La bandera se deriva contra la banda de SU edad (lactante 10.0–14.0), no la
        // de adulto: Hb 9.0 < 10.0 → BAJO; 12.0 dentro de [10.0, 14.0] → NORMAL.
        $this->assertSame(ResultFlag::LOW, $rango->classify(9.0), 'Hb 9.0 es baja para el lactante.');
        $this->assertSame(ResultFlag::NORMAL, $rango->classify(12.0), 'Hb 12.0 es normal para el lactante.');
    }

    public function test_bandas_de_edad_no_se_solapan(): void
    {
        $this->seedStudyTypes();
        (new AnalyteReferenceSeeder())->run();

        $hemoglobina = Analyte::where('name', 'Hemoglobina')->first();

        // Cada edad muestreada (incluyendo los bordes de banda) debe caer en EXACTAMENTE
        // un rango neutro aplicable: bandas contiguas y sin solape.
        foreach ([0, 30, 31, 365, 366, 2190, 4380, 4381, 6569, 6570, 30 * 365] as $edadDias) {
            $aplicables = $hemoglobina->referenceRanges()
                ->applicableTo('any', $edadDias)
                ->where('sex', 'any') // excluye las adultas M/F para contar solo neutras
                ->count();

            // 0..6569 → exactamente una banda pediátrica neutra; 6570+ el adulto es M/F
            // (no 'any'), así que no hay banda neutra → 0.
            $esperado = $edadDias < 6570 ? 1 : 0;
            $this->assertSame($esperado, $aplicables, "Edad {$edadDias} días: {$esperado} banda(s) neutra(s) aplicable(s).");
        }
    }

    public function test_no_fabrica_catalogo_si_falta_el_study_type(): void
    {
        // Sin sembrar ningún study_type: el seeder omite sin fallar y no crea analitos.
        (new AnalyteReferenceSeeder())->run();

        $this->assertSame(0, Analyte::count(), 'Sin study_types, no siembra analitos.');
        $this->assertSame(0, ReferenceRange::count(), 'Sin analitos, no siembra rangos.');
    }
}
