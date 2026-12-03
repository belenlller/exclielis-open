<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Entrega de resultados. El ciclo RIS
     * cierra con 3 (Para entrega) → 4 (Entregado) capturando a quién se entregó.
     * Para que la entrega sí se registre, la UI la hace de un clic sobre el badge.
     */
    public function up(): void
    {
        Schema::table('studies', function (Blueprint $table) {
            $table->string('delivered_to')->nullable()->after('notes');
            $table->dateTime('delivered_at')->nullable()->after('delivered_to');
        });
    }

    public function down(): void
    {
        Schema::table('studies', function (Blueprint $table) {
            $table->dropColumn(['delivered_to', 'delivered_at']);
        });
    }
};
