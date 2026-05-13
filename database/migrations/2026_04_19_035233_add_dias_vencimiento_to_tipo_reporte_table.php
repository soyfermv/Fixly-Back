<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tipo_reporte', function (Blueprint $table) {
            if (!Schema::hasColumn('tipo_reporte', 'dias_vencimiento')) {
                $table->integer('dias_vencimiento')->default(15);
            }
        });
    }

    public function down(): void
    {
        Schema::table('tipo_reporte', function (Blueprint $table) {
            if (Schema::hasColumn('tipo_reporte', 'dias_vencimiento')) {
                $table->dropColumn('dias_vencimiento');
            }
        });
    }
};