<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Dos capacidades transversales que el LIS CONSERVA:
     * 1. document_seals — sello criptográfico de documentos clínicos finalizados:
     *    SHA-256 del contenido canónico + encadenamiento con el sello anterior
     *    (tamper-evident). Base de la integridad NOM-004 y del futuro sellado
     *    NOM-151 vía PSC.
     * 2. cie_codes + study_diagnoses — codificación de diagnósticos (diagnóstico
     *    presuntivo del médico solicitante).
     *
     * Retiro quirúrgico (2026-07-24): esta migración creaba
     * además beds/bed_assignments y crash_carts/crash_cart_checks (camas de
     * recuperación y carro rojo), propios del hospital y ajenos al laboratorio.
     * Se retiraron.
     */
    public function up(): void
    {
        Schema::create('document_seals', function (Blueprint $table) {
            $table->id();
            $table->string('sealable_type');             // clase del documento
            $table->unsignedBigInteger('sealable_id');
            $table->string('algorithm', 20)->default('sha256');
            $table->string('content_hash', 64);           // hash del contenido canónico
            $table->string('prev_hash', 64)->nullable();  // cadena: hash del sello anterior
            $table->string('seal_hash', 64);               // sha256(content_hash + prev_hash + meta)
            $table->foreignId('signed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('sealed_at');
            $table->timestamps();

            $table->index(['sealable_type', 'sealable_id']);
        });

        Schema::create('cie_codes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('title');
            $table->string('edition', 10)->default('CIE-11');
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('study_diagnoses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('study_id')->constrained('studies')->cascadeOnDelete();
            $table->string('cie_code', 20)->nullable();   // del catálogo (o null si es libre)
            $table->string('cie_title');                  // título al momento de capturar
            $table->string('kind', 20)->default('principal'); // preoperatorio/postoperatorio/principal
            $table->boolean('is_primary')->default(false);
            $table->string('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['study_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('study_diagnoses');
        Schema::dropIfExists('cie_codes');
        Schema::dropIfExists('document_seals');
    }
};
