<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Revisión general 2026-11-23 (rendimiento). Solo AGREGA índices; no toca columnas ni datos.
 *
 * - studies(study_date): orden «más recientes primero» de la bandeja del laboratorio, el tablero y
 *   la lista de interpretaciones, y los rangos por día (`whereBetween`) del worklist y la agenda.
 * - studies(branch_id, study_date): las mismas consultas cuando el usuario está acotado a su sucursal.
 *   En MySQL sustituye en la práctica al índice simple de la llave foránea `branch_id` para estas
 *   lecturas (la FK conserva el suyo).
 * - payments(created_at): cobro del día y serie de ingresos del tablero.
 *
 * Nombres explícitos de 64 caracteres o menos (MySQL estricto en el servidor, SQLite en pruebas).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('studies', function (Blueprint $table) {
            $table->index('study_date', 'studies_study_date_idx');
            $table->index(['branch_id', 'study_date'], 'studies_branch_study_date_idx');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->index('created_at', 'payments_created_at_idx');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex('payments_created_at_idx');
        });

        Schema::table('studies', function (Blueprint $table) {
            $table->dropIndex('studies_branch_study_date_idx');
            $table->dropIndex('studies_study_date_idx');
        });
    }
};
