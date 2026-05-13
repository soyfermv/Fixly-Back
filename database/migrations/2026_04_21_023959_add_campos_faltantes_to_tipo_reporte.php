<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('tipo_reporte', function (Blueprint $table) {
            // Solo las agregamos si no existen para evitar errores
            if (!Schema::hasColumn('tipo_reporte', 'recargo')) {
                $table->decimal('recargo', 10, 2)->default(0)->after('comision');
            }
            if (!Schema::hasColumn('tipo_reporte', 'dias_vencimiento')) {
                $table->integer('dias_vencimiento')->default(15)->after('recargo');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tipo_reporte', function (Blueprint $table) {
            //
        });
    }
};
