<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * RANGOS DE REFERENCIA por edad/sexo.
 *
 * Un rango de referencia define el intervalo [low, high] esperado para un analito
 * en una población (sexo + banda de edad). Con esto, un resultado se marca
 * "fuera de rango" de forma DERIVADA en tiempo de reporte — nunca hardcodeando
 * límites en código ni cacheando un flag en el resultado.
 *
 * La edad se normaliza a DÍAS (`age_min_days`/`age_max_days`) para comparar sin
 * ambigüedad recién-nacido↔adulto mayor; `null` = extremo abierto. Ambos límites
 * (`low`/`high`) son nullable para admitir intervalos de un solo lado. La vigencia
 * (`effective_from`/`effective_to`) permite versionar los rangos sin borrar el
 * histórico cuando el laboratorio actualiza sus valores de referencia.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reference_ranges', function (Blueprint $table) {
            $table->id();
            // Verdad de dominio #6: FK a catálogo con restrict — un analito con
            // rangos definidos NO se puede borrar (integridad del catálogo).
            $table->foreignId('analyte_id')->constrained('analytes')->restrictOnDelete();
            $table->enum('sex', ['M', 'F', 'any'])->default('any'); // población objetivo del rango
            $table->unsignedInteger('age_min_days')->nullable();    // extremo abierto si null
            $table->unsignedInteger('age_max_days')->nullable();    // extremo abierto si null
            $table->decimal('low', 12, 4)->nullable();              // límite inferior (null = sin cota inferior)
            $table->decimal('high', 12, 4)->nullable();             // límite superior (null = sin cota superior)
            $table->string('unit_ucum')->nullable();                // unidad del rango (debe casar con el analito)
            $table->date('effective_from')->nullable();             // vigencia: inicio
            $table->date('effective_to')->nullable();               // vigencia: fin (null = vigente)
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->index('analyte_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reference_ranges');
    }
};
