<?php

namespace Tests\Feature;

use App\Models\FeeRule;
use App\Models\LabArea;
use App\Models\Payer;
use App\Models\StudyType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Candado del lookup de honorarios POR ESPECIFICIDAD:
 * los honorarios son DATOS (fee_rules), nunca código, y la regla aplicable se resuelve de lo más
 * específico a lo más general:
 *   study_type+payer → study_type → payer → global (ambas claves NULL).
 *
 * La consulta vive ahora en una FUENTE ÚNICA — `FeeRule::resolveFor()` — que sustituyó
 * la copia duplicada VERBATIM que había en `WorklistController` y `AgendaController`. Este candado
 * protege la regla de negocio: si alguien invirtiera el orden de especificidad, olvidara filtrar
 * `active`, o rompiera la precedencia de study_type sobre payer, el test se pone rojo.
 *
 * Corre en SQLite `:memory:` (tests), que bajo `ORDER BY ... DESC` ordena los valores NO nulos ANTES
 * que NULL — igual que MariaDB (dev) —, de modo que el candado reproduce fielmente la resolución de
 * producción. No cambia comportamiento de producto: agrega tests sobre código extraído sin cambiar
 * su semántica de consulta.
 */
class FeeRuleSpecificityResolutionTest extends TestCase
{
    use RefreshDatabase;

    private int $studyTypeId;
    private int $payerId;

    protected function setUp(): void
    {
        parent::setUp();

        $labArea = LabArea::create(['name' => 'Química Clínica']);
        $this->studyTypeId = StudyType::create([
            'lab_area_id' => $labArea->id,
            'name' => 'Glucosa',
        ])->id;
        $this->payerId = Payer::create(['name' => 'Particular'])->id;
    }

    /** Crea una regla de honorario a un nivel de especificidad dado (sin PHI, es dato de negocio). */
    private function makeRule(?int $studyTypeId, ?int $payerId, string $name, bool $active = true): FeeRule
    {
        return FeeRule::create([
            'name' => $name,
            'study_type_id' => $studyTypeId,
            'payer_id' => $payerId,
            'calculation_type' => 'fixed',
            'value' => 100,
            'applies_to' => 'doctor',
            'active' => $active,
        ]);
    }

    public function test_la_regla_mas_especifica_gana_sobre_las_generales(): void
    {
        // Las 4 reglas aplican al mismo (studyType, payer); la de ambas claves debe ganar.
        $this->makeRule(null, null, 'global');
        $this->makeRule(null, $this->payerId, 'solo-payer');
        $this->makeRule($this->studyTypeId, null, 'solo-study-type');
        $especifica = $this->makeRule($this->studyTypeId, $this->payerId, 'study-type+payer');

        $resuelta = FeeRule::resolveFor($this->studyTypeId, $this->payerId);

        $this->assertNotNull($resuelta);
        $this->assertSame($especifica->id, $resuelta->id, 'La regla study_type+payer debe ganar');
    }

    public function test_cae_en_cascada_por_niveles_de_especificidad(): void
    {
        // Sin la combinada: gana study_type-only sobre payer-only y global.
        $this->makeRule(null, null, 'global');
        $this->makeRule(null, $this->payerId, 'solo-payer');
        $soloStudyType = $this->makeRule($this->studyTypeId, null, 'solo-study-type');

        $this->assertSame(
            $soloStudyType->id,
            FeeRule::resolveFor($this->studyTypeId, $this->payerId)?->id,
            'Sin la combinada, study_type-only manda sobre payer-only y global'
        );
    }

    public function test_study_type_pesa_mas_que_payer_ante_mismo_nivel(): void
    {
        // Solo existen study_type-only y payer-only (ninguna combinada): manda study_type,
        // porque study_type_id es la clave PRIMARIA del orden por especificidad.
        $soloStudyType = $this->makeRule($this->studyTypeId, null, 'solo-study-type');
        $this->makeRule(null, $this->payerId, 'solo-payer');

        $this->assertSame(
            $soloStudyType->id,
            FeeRule::resolveFor($this->studyTypeId, $this->payerId)?->id,
            'study_type pesa más que payer ante el mismo nivel de especificidad'
        );
    }

    public function test_payer_only_gana_cuando_no_hay_regla_de_study_type(): void
    {
        $this->makeRule(null, null, 'global');
        $soloPayer = $this->makeRule(null, $this->payerId, 'solo-payer');

        $this->assertSame(
            $soloPayer->id,
            FeeRule::resolveFor($this->studyTypeId, $this->payerId)?->id,
            'Sin regla de study_type, payer-only manda sobre global'
        );
    }

    public function test_ignora_las_reglas_inactivas(): void
    {
        // La más específica está INACTIVA → no debe elegirse; gana la activa menos específica.
        $this->makeRule($this->studyTypeId, $this->payerId, 'especifica-inactiva', active: false);
        $global = $this->makeRule(null, null, 'global-activa');

        $this->assertSame(
            $global->id,
            FeeRule::resolveFor($this->studyTypeId, $this->payerId)?->id,
            'Una regla inactiva no se resuelve aunque sea la más específica'
        );
    }

    public function test_devuelve_null_cuando_ninguna_regla_aplica(): void
    {
        // Regla de OTRO study_type y sin regla global: no aplica a este par → null.
        // Honestidad de negocio: no se fabrica un honorario que no existe como dato.
        $otroLabArea = LabArea::create(['name' => 'Hematología']);
        $otroStudyType = StudyType::create(['lab_area_id' => $otroLabArea->id, 'name' => 'Hemograma']);
        $this->makeRule($otroStudyType->id, $this->payerId, 'otro-study-type');

        $this->assertNull(
            FeeRule::resolveFor($this->studyTypeId, $this->payerId),
            'Sin regla aplicable (ni global), resolveFor devuelve null'
        );
    }
}
