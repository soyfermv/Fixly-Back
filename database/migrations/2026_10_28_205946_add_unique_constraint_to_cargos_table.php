<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cargos', function (Blueprint $table) {
            // Restricción única para evitar duplicados recurrentes en el mismo lote, concepto y periodo.
            $table->unique(['id_lote', 'id_concepto_pago', 'periodo_cobro'], 'cargos_lote_concepto_periodo_unique');
        });
    }

    public function down(): void
    {
        Schema::table('cargos', function (Blueprint $table) {
            $table->dropUnique('cargos_lote_concepto_periodo_unique');
        });
    }
};
