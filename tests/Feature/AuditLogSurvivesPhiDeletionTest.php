<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Patient;
use App\Models\Study;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Candado de la bitácora append-only que DEBE SOBREVIVIR al borrado de PHI
 * (NOM-004 expediente clínico + LFPDPPP).
 *
 * La migración 2026_06_14_000010_fix_audit_log_description_and_phi_cascade.php
 * corrige un bug HEREDADO del RIS de origen: `audit_log.patient_id`/`study_id` usaban
 * `cascadeOnDelete()`, así que borrar un paciente/estudio BORRABA su bitácora.
 * NOM-004/LFPDPPP exigen lo contrario → la migración las pasó a `nullOnDelete()`:
 * la fila de bitácora sobrevive y solo se anula la FK que apunta a la PHI borrada.
 *
 * Antes de este archivo ningún test ejercitaba ese borrado: `SchemaBootsTest` solo
 * ancla la EXISTENCIA de `audit_log`, no su comportamiento ON DELETE. Es un candado
 * de regresión — si alguien reintrodujera `cascadeOnDelete()` (o quitara la columna
 * `description`), este test se pondría rojo. No cambia comportamiento de
 * producto: solo agrega tests.
 *
 * Nota: el entorno de test corre SQLite `:memory:` con `foreign_key_constraints`
 * en `true` (config/database.php:40), así que el `ON DELETE SET NULL` de la FK sí
 * se ejerce de verdad; y ni `Patient` ni `Study` usan SoftDeletes, de modo que
 * `delete()` dispara el borrado físico que activa la regla FK.
 */
class AuditLogSurvivesPhiDeletionTest extends TestCase
{
    use RefreshDatabase;

    /** Grafo mínimo branch → payer → patient → study, sin PHI real. */
    private function makePatientWithStudy(): array
    {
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

        return [$patient, $study];
    }

    public function test_la_bitacora_sobrevive_al_borrado_de_paciente_y_estudio_anulando_la_fk(): void
    {
        [$patient, $study] = $this->makePatientWithStudy();

        $log = AuditLog::create([
            'action' => 'VIEW_PATIENT',
            'description' => 'Acceso a PHI del paciente',
            'patient_id' => $patient->id,
            'study_id' => $study->id,
        ]);

        // Borrado FÍSICO (ninguno usa SoftDeletes) → dispara la regla FK en BD.
        // Se borra primero el estudio: `studies.patient_id` es cascadeOnDelete
        // (dato clínico), pero eso no debe arrastrar la bitácora.
        $study->delete();
        $patient->delete();

        // 1. La fila de bitácora SIGUE existiendo (append-only, NOM-004): la PHI se
        //    fue, el rastro de quién/qué se hizo NO.
        $this->assertDatabaseHas('audit_log', [
            'id' => $log->id,
            'action' => 'VIEW_PATIENT',
        ]);

        $fresh = $log->fresh();
        $this->assertNotNull($fresh, 'La bitácora debe sobrevivir al borrado de PHI');

        // 2. nullOnDelete: las FK a la PHI borrada se anulan (no cascada).
        $this->assertNull($fresh->patient_id, 'patient_id se anula (nullOnDelete), no cascada');
        $this->assertNull($fresh->study_id, 'study_id se anula (nullOnDelete), no cascada');

        // 3. El texto legible (columna `description`) se conserva.
        $this->assertSame('Acceso a PHI del paciente', $fresh->description);
    }

    public function test_la_bitacora_es_append_only_sin_columna_updated_at(): void
    {
        // La verdad append-only tiene dos capas: el modelo desactiva UPDATED_AT y la
        // tabla ni siquiera define la columna. La bitácora no se "actualiza": se agrega.
        $this->assertNull(AuditLog::UPDATED_AT, 'AuditLog::UPDATED_AT debe ser null (append-only)');
        $this->assertFalse(
            Schema::hasColumn('audit_log', 'updated_at'),
            'audit_log no debe tener columna updated_at (append-only, NOM-004)'
        );
    }
}
