<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration {
    public function up(): void
    {
        Schema::table('tipo_reporte', function (Blueprint $table) {
            $table->foreignId('id_fraccionamiento')->nullable()->constrained('fraccionamientos')->restrictOnDelete();
        });
        Schema::table('cargos', function (Blueprint $table) {
            $table->date('recargo_aplicado_hasta')->nullable();
            $table->date('periodo_cobro')->nullable();
            $table->unique(['id_lote', 'id_concepto_pago', 'periodo_cobro'], 'cargos_periodo_unico');
            $table->dropForeign(['id_usuario']);
            $table->dropForeign(['id_lote']);
            $table->foreign('id_usuario')->references('id')->on('usuarios')->restrictOnDelete();
            $table->foreign('id_lote')->references('id')->on('lotes')->restrictOnDelete();
        });
        Schema::table('pagos', function (Blueprint $table) {
            $table->dropForeign(['id_usuario']);
            $table->foreign('id_usuario')->references('id')->on('usuarios')->restrictOnDelete();
        });
        // Preserve amounts already charged; do not reapply historical daily surcharges.
        DB::table('cargos')->where('monto_recargo', '>', 0)->whereDate('fecha_vencimiento', '<', today())
            ->update(['recargo_aplicado_hasta' => today()->toDateString()]);
        DB::table('lote_concepto')->whereNull('created_at')->update(['created_at' => now(), 'updated_at' => now()]);
        Schema::create('billing_checkpoints', function (Blueprint $table) {
            $table->string('clave')->primary();
            $table->date('procesado_hasta');
        });
        DB::table('billing_checkpoints')->insert(['clave' => 'cargos_recurrentes', 'procesado_hasta' => today()->subDay()->toDateString()]);
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_checkpoints');
        Schema::table('pagos', function (Blueprint $table) {
            $table->dropForeign(['id_usuario']);
            $table->foreign('id_usuario')->references('id')->on('usuarios')->cascadeOnDelete();
        });
        Schema::table('cargos', function (Blueprint $table) {
            $table->dropForeign(['id_usuario']);
            $table->dropForeign(['id_lote']);
            $table->foreign('id_usuario')->references('id')->on('usuarios')->cascadeOnDelete();
            $table->foreign('id_lote')->references('id')->on('lotes')->cascadeOnDelete();
            $table->dropUnique('cargos_periodo_unico');
            $table->dropColumn(['recargo_aplicado_hasta', 'periodo_cobro']);
        });
        Schema::table('tipo_reporte', fn (Blueprint $table) => $table->dropConstrainedForeignId('id_fraccionamiento'));
    }
};
