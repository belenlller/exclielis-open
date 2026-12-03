<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * RESULTADO de analito con VERSIONADO INMUTABLE.
 *
 * Es donde el laboratorio persiste el valor medido de cada analito dentro de un
 * estudio. Sigue la regla de versionado (una sola versión vigente + historial
 * versionado, corregir = versión nueva, la previa queda sellada) — el mismo patrón
 * ya verificado en `interpretations`: `is_current` es NULLABLE y el índice único
 * `(study_id, analyte_id, is_current)` deja pasar múltiples NULL en MariaDB pero
 * solo un `true`. Así una corrección NO edita el valor previo en sitio (NOM-004
 * append-only): marca la versión anterior `is_current = NULL` y crea una nueva.
 *
 * La bandera fuera-de-rango NO se guarda aquí: se DERIVA en tiempo de lectura vía
 * `Analyte::flagFor()` (nunca se cachea). Lo que sí se guarda
 * son los INSUMOS de esa derivación AL MOMENTO DEL RESULTADO —`sex` y `age_days`—
 * para que la bandera histórica sea reproducible aunque el paciente se corrija
 * después (la edad de hoy no es la edad al medir).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('results', function (Blueprint $table) {
            $table->id();

            // Dato clínico hijo del estudio: cascade como en `interpretations`
            // (si el estudio se borra, sus resultados se van con él).
            $table->foreignId('study_id')->constrained('studies')->cascadeOnDelete();

            // Verdad de dominio #6: FK a catálogo con restrict — un analito con
            // resultados capturados NO se puede borrar (integridad del catálogo).
            $table->foreignId('analyte_id')->constrained('analytes')->restrictOnDelete();

            // Quién capturó el valor (auditoría). nullOnDelete: la baja del usuario
            // no borra el resultado clínico.
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();

            // Valor medido. Numérico para analitos cuantitativos (la mayoría, con su
            // bandera derivada) y texto para cualitativos ("Positivo", "No reactivo").
            $table->decimal('value_num', 18, 6)->nullable();
            $table->string('value_text')->nullable();
            $table->string('unit_ucum')->nullable(); // snapshot de la unidad reportada

            // Insumos de la derivación de bandera, capturados AL MOMENTO del resultado.
            // NO es la bandera (esa se deriva y nunca se cachea): es el sexo/edad del
            // paciente cuando se midió, para reproducir la bandera histórica.
            $table->enum('sex', ['M', 'F', 'any'])->default('any');
            $table->unsignedInteger('age_days')->nullable(); // edad en días al medir; null = desconocida
            $table->dateTime('measured_at')->nullable();     // momento de la medición/captura

            $table->string('notes')->nullable();

            // Versionado inmutable (espejo de `interpretations`).
            $table->boolean('is_current')->nullable()->default(true); // NULL en versiones viejas (MariaDB permite múltiples NULL en el unique)
            $table->unsignedInteger('version')->default(1);

            $table->timestamps();

            $table->index(['study_id', 'analyte_id']);
            // Una sola versión vigente por (estudio, analito): solo un `is_current = true`.
            $table->unique(['study_id', 'analyte_id', 'is_current']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('results');
    }
};
