<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogo de ANALITOS del laboratorio.
 *
 * Un analito es la magnitud medible concreta (glucosa, hemoglobina, leucocitos…)
 * que se reporta dentro de un estudio. Cuelga del catálogo `study_types`: p. ej. la
 * "Biometría Hemática" (study_type) contiene varios analitos.
 *
 * Columnas de interoperabilidad (NOM-024 / SIRES): `loinc_code` (vocabulario LOINC,
 * el estándar de laboratorio) y `unit_ucum` (unidad en notación UCUM). Se crean YA
 * aunque el poblado del catálogo LOINC llegue en un corte posterior — la columna
 * debe existir para que el esquema no bloquee la carga futura.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('analytes', function (Blueprint $table) {
            $table->id();
            // Verdad de dominio #6: FK a catálogo con restrict — un tipo de estudio
            // con analitos definidos NO se puede borrar (integridad del catálogo).
            $table->foreignId('study_type_id')->constrained('study_types')->restrictOnDelete();
            $table->string('name');
            $table->string('code')->nullable();       // código interno del laboratorio (opcional)
            $table->string('loinc_code')->nullable();  // interoperabilidad NOM-024/SIRES (LOINC)
            $table->string('unit_ucum')->nullable();   // unidad de medida en notación UCUM
            $table->unsignedTinyInteger('decimals')->default(2); // decimales de despliegue del resultado numérico
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->index('study_type_id');
            $table->index('loinc_code');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytes');
    }
};
