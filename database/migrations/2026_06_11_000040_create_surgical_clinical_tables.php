<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Consentimientos informados (NOM-004 §10 y NOM-007 §4.4.2/4.5).
     *
     * Retiro quirúrgico (2026-07-24): esta migración creaba
     * además `anesthesia_records`, `surgical_checklists` y `nursing_records`, del
     * bloque quirúrgico/hospitalario heredado del RIS de origen que no aplica al laboratorio.
     * Se retiraron. `consent_forms` SE CONSERVA: el consentimiento informado es
     * requisito expreso de la NOM-007 para el laboratorio clínico.
     */
    public function up(): void
    {
        Schema::create('consent_forms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->foreignId('study_id')->nullable()->constrained('studies')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            // procedimiento / datos_personales / aviso_privacidad (LFPDPPP 2025)
            $table->string('type', 30);
            $table->longText('content');                      // texto del consentimiento
            $table->string('signature_path')->nullable();     // firma digital (PNG en uploads) opcional
            $table->string('witness')->nullable();
            $table->dateTime('signed_at')->nullable();        // null = pendiente de firma
            $table->timestamps();

            $table->index(['patient_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consent_forms');
    }
};
