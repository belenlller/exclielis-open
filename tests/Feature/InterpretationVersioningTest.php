<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Interpretation;
use App\Models\LabArea;
use App\Models\Patient;
use App\Models\Study;
use App\Models\StudyType;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Candado del versionado de `Interpretation`: UNA sola versión vigente por
 * (`study_id`, `study_type_id`), historial versionado inmutable, y el sello de las versiones viejas con
 * `is_current = NULL` (NUNCA `false`).
 *
 * Complementa a `AnalyteResultVersioningTest`, que fija lo mismo para `Result`.
 * El versionado de Interpretation NO vive en un método de modelo sino en
 * `InterpretationController::store()`, así que aquí se ejercita por la ruta real
 * `POST /interpretations` (gate `escribir-interpretacion`) y, además, se fija el
 * candado de ESQUEMA (índice único `study_id,study_type_id,is_current`) que respalda
 * la invariante a nivel BD y demuestra por qué el sello debe ser `NULL` y no `false`.
 */
class InterpretationVersioningTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: Study, 1: StudyType} */
    private function makeStudyAndType(): array
    {
        $area = LabArea::create(['name' => 'Patología Clínica', 'code' => 'PAT']);
        $studyType = StudyType::create([
            'lab_area_id' => $area->id, 'name' => 'Estudio interpretable',
            'is_interpretable' => true, 'active' => true,
        ]);

        $branchId = DB::table('branches')->insertGetId(['name' => 'Sucursal Prueba']);
        $payerId = DB::table('payers')->insertGetId(['name' => 'Particular', 'active' => true]);

        $patient = Patient::create([
            'first_name' => 'Ana', 'paternal_last_name' => 'Prueba',
            'birth_date' => '1990-01-01', 'municipality' => 'CHIHUAHUA',
            'phone_primary' => '6140000000',
        ]);

        $study = Study::create([
            'patient_id' => $patient->id, 'branch_id' => $branchId,
            'payer_id' => $payerId, 'study_date' => now(),
        ]);

        return [$study, $studyType];
    }

    private function user(UserRole $role, string $email): User
    {
        return User::create([
            'name' => 'U '.$email, 'email' => $email,
            'password' => bcrypt('x'), 'role' => $role, 'active' => true,
        ]);
    }

    public function test_corregir_una_interpretacion_crea_version_nueva_y_sella_la_previa_con_null(): void
    {
        [$study, $studyType] = $this->makeStudyAndType();
        $medico = $this->user(UserRole::MEDICO, 'medico@lis.test');

        // Primera versión (borrador).
        $this->actingAs($medico)->post('/interpretations', [
            'study_id' => $study->id,
            'study_type_id' => $studyType->id,
            'text' => 'Hallazgos iniciales.',
        ])->assertRedirect();

        $v1 = Interpretation::where('study_id', $study->id)
            ->where('study_type_id', $studyType->id)->current()->firstOrFail();
        $this->assertSame(1, $v1->version);
        $this->assertTrue($v1->is_current);

        // Corrección: NO edita la fila previa, crea otra versión.
        $this->actingAs($medico)->post('/interpretations', [
            'study_id' => $study->id,
            'study_type_id' => $studyType->id,
            'text' => 'Hallazgos corregidos.',
        ])->assertRedirect();

        $v2 = Interpretation::where('study_id', $study->id)
            ->where('study_type_id', $studyType->id)->current()->firstOrFail();
        $this->assertSame(2, $v2->version);
        $this->assertTrue($v2->is_current);

        // La versión previa se sella con NULL (no false) y su texto queda intacto (NOM-004).
        $v1Fresh = $v1->fresh();
        $this->assertNull($v1Fresh->is_current, 'La versión vieja se sella con NULL, no false (unicidad MariaDB/SQLite).');
        $this->assertSame('Hallazgos iniciales.', $v1Fresh->text, 'El texto previo NO se edita en sitio (NOM-004).');

        // Una sola vigente; el historial completo sobrevive (dos filas).
        $this->assertSame(1, Interpretation::where('study_id', $study->id)
            ->where('study_type_id', $studyType->id)->current()->count());
        $this->assertSame(2, Interpretation::where('study_id', $study->id)
            ->where('study_type_id', $studyType->id)->count());
    }

    public function test_solo_medicos_pueden_escribir_interpretacion(): void
    {
        [$study, $studyType] = $this->makeStudyAndType();
        $recepcion = $this->user(UserRole::RECEPCION, 'rec@lis.test');

        // El gate `escribir-interpretacion` es solo para médicos: recepción → 403.
        $this->actingAs($recepcion)->post('/interpretations', [
            'study_id' => $study->id,
            'study_type_id' => $studyType->id,
            'text' => 'No debería poder guardar.',
        ])->assertForbidden();

        $this->assertSame(0, Interpretation::count(), 'Un rol sin permiso no crea ninguna interpretación.');
    }

    public function test_el_indice_unico_rechaza_dos_vigentes_del_mismo_estudio_y_tipo(): void
    {
        [$study, $studyType] = $this->makeStudyAndType();

        Interpretation::create([
            'study_id' => $study->id, 'study_type_id' => $studyType->id,
            'text' => 'v1', 'is_current' => true, 'version' => 1, 'status' => 9,
        ]);

        // Un segundo registro VIGENTE para el mismo (estudio, tipo) viola el índice único:
        // el candado de "una sola versión vigente" está en la BD, no solo en el controlador.
        $this->expectException(QueryException::class);
        Interpretation::create([
            'study_id' => $study->id, 'study_type_id' => $studyType->id,
            'text' => 'v2', 'is_current' => true, 'version' => 2, 'status' => 9,
        ]);
    }

    public function test_varias_historicas_en_null_conviven_pero_con_false_colisionan(): void
    {
        [$study, $studyType] = $this->makeStudyAndType();

        // Dos históricas selladas con NULL conviven: la BD trata cada NULL como distinto,
        // así el historial versionado crece sin límite (por eso el sello es NULL).
        Interpretation::create([
            'study_id' => $study->id, 'study_type_id' => $studyType->id,
            'text' => 'hist 1', 'is_current' => null, 'version' => 1, 'status' => 11,
        ]);
        Interpretation::create([
            'study_id' => $study->id, 'study_type_id' => $studyType->id,
            'text' => 'hist 2', 'is_current' => null, 'version' => 2, 'status' => 11,
        ]);
        $this->assertSame(2, Interpretation::where('study_id', $study->id)
            ->where('study_type_id', $studyType->id)->count());

        // Pero sellar con `false` NO escala: dos históricas con is_current=false chocan en
        // el índice único → exactamente el fallo silencioso que esta regla previene ("Nunca uses false").
        Interpretation::create([
            'study_id' => $study->id, 'study_type_id' => $studyType->id,
            'text' => 'false 1', 'is_current' => false, 'version' => 3, 'status' => 11,
        ]);
        $this->expectException(QueryException::class);
        Interpretation::create([
            'study_id' => $study->id, 'study_type_id' => $studyType->id,
            'text' => 'false 2', 'is_current' => false, 'version' => 4, 'status' => 11,
        ]);
    }
}
