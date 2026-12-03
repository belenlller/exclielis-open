<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Bloqueos de agenda ("reservado"). Un bloqueo aparta un
     * rango horario sin paciente: ausencia, día cerrado, mantenimiento.
     * El bloqueo aplica a toda la sucursal en el rango (el LIS no agenda
     * por equipo).
     */
    public function up(): void
    {
        Schema::create('agenda_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('reason')->nullable();          // ej. "Mantenimiento TAC"
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['branch_id', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agenda_blocks');
    }
};
