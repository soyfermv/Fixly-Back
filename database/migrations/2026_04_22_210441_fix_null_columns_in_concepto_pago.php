<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up()
    {
        // 1. Limpiamos los nulos existentes primero
        DB::table('concepto_pago')->whereNull('dia_cobro')->update(['dia_cobro' => 1]);
        DB::table('concepto_pago')->whereNull('dias_gracia')->update(['dias_gracia' => 0]);
        DB::table('concepto_pago')->whereNull('monto_base')->update(['monto_base' => 0]);
        DB::table('concepto_pago')->whereNull('recargo')->update(['recargo' => 0]);

        // 2. Ahora sí, aplicamos el cambio de estructura
        Schema::table('concepto_pago', function (Blueprint $table) {
            $table->integer('dia_cobro')->default(1)->change();
            $table->integer('dias_gracia')->default(0)->change();
            $table->decimal('monto_base', 10, 2)->default(0.00)->change();
            $table->decimal('recargo', 10, 2)->default(0.00)->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('concepto_pago', function (Blueprint $table) {
            //
        });
    }
};