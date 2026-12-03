<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Prueba que el esquema heredado del RIS de origen (42 migraciones)
 * arranca completo bajo el harness de pruebas (RefreshDatabase, sqlite :memory:).
 * Si una migración futura rompe el arranque del esquema de test, esto lo detecta
 * antes de que cualquier Feature test con base de datos falle sin explicación.
 *
 * Además ancla que las tablas de las verdades de dominio existen:
 * la verdad del cobro (payments + payment_categories), la bitácora (audit_log)
 * y la entrega por token opaco (result_tokens).
 */
class SchemaBootsTest extends TestCase
{
    use RefreshDatabase;

    public function test_el_esquema_completo_arranca_bajo_el_harness(): void
    {
        // Si RefreshDatabase no hubiera podido migrar, no llegaríamos aquí.
        $this->assertTrue(Schema::hasTable('migrations'));
    }

    public function test_existen_las_tablas_de_las_verdades_de_dominio(): void
    {
        foreach (['payments', 'payment_categories', 'audit_log', 'result_tokens', 'studies'] as $tabla) {
            $this->assertTrue(Schema::hasTable($tabla), "Falta la tabla de dominio: {$tabla}");
        }
    }

    public function test_audit_log_no_tiene_columna_updated_at(): void
    {
        // Verdad de dominio: audit_log es append-only (UPDATED_AT = null).
        $this->assertFalse(
            Schema::hasColumn('audit_log', 'updated_at'),
            'audit_log NO debe tener updated_at: es append-only'
        );
    }
}
