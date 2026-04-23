<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cargos', function (Blueprint $table) {
            $table->foreignId('id_concepto_pago')
                  ->nullable()
                  ->change();

            $table->foreignId('id_lote')
                  ->nullable()
                  ->change();

            if (!Schema::hasColumn('cargos', 'origen')) {
                $table->enum('origen', ['periodico', 'reporte'])
                      ->default('periodico')
                      ->after('id_fraccionamiento');
            }
        });
    }

    public function down(): void
    {
        Schema::table('cargos', function (Blueprint $table) {
            $table->foreignId('id_concepto_pago')
                  ->nullable(false)
                  ->change();

            $table->foreignId('id_lote')
                  ->nullable(false)
                  ->change();

            if (Schema::hasColumn('cargos', 'origen')) {
                $table->dropColumn('origen');
            }
        });
    }
};