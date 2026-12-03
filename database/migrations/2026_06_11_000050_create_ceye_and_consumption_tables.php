<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Almacenes y consumo real de insumos por estudio.
     *
     * Retiro quirúrgico (2026-07-24): esta migración creaba
     * además `sterilization_loads` y `sterilization_load_study` (CEYE — cargas de
     * autoclave), propias del quirófano y ajenas al laboratorio. Se retiraron.
     *
     * SE CONSERVAN:
     * - warehouses: almacenes por sucursal; en el LIS sostienen el inventario de
     *   REACTIVOS y materiales de control.
     * - study_material_consumptions: consumo real de insumos por estudio
     *   (reactivo gastado por determinación).
     */
    public function up(): void
    {
        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('name');
            $table->string('type', 20)->default('general'); // general / reactivos / refrigerado
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->unique(['branch_id', 'name']);
        });

        Schema::create('study_material_consumptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('study_id')->constrained('studies')->cascadeOnDelete();
            $table->foreignId('material_id')->constrained('materials')->restrictOnDelete();
            $table->decimal('quantity', 8, 2);
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['study_id', 'material_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('study_material_consumptions');
        Schema::dropIfExists('warehouses');
    }
};
