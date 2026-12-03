<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pin de pacientes fijados (patrón transversal EXCLIE).
 *
 * Tabla pivote POR-USUARIO: el pin es del médico/personal, no de la organización.
 * `unique(user_id, patient_id)` evita fijar dos veces al mismo paciente.
 *
 * FKs: ambas cascadeOnDelete porque el pin es un atajo personal,
 * no PHI clínica. Si se borra el usuario, su lista personal muere con él; si se
 * borra el paciente, el marcador al paciente inexistente carece de sentido. La
 * bitácora (audit_log) NO depende de esta tabla, así que sigue sobreviviendo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_pinned_patients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            // Nivel de seguimiento: Critico / Estable / Observacion / Nuevo.
            $table->string('status')->default('Nuevo');
            // Razón del seguimiento ("post-operatorio", "resultado crítico", etc.).
            $table->text('reason')->nullable();
            // Orden manual de los fijados en el menú.
            $table->integer('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['user_id', 'patient_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_pinned_patients');
    }
};
