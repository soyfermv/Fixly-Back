<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reportes', function (Blueprint $table) {
            if (!Schema::hasColumn('reportes', 'id_tipo_reporte')) {
                $table->foreignId('id_tipo_reporte')->nullable()->after('id_lote')->constrained('tipo_reporte');
            }
        });
    }

    public function down(): void
    {
        Schema::table('reportes', function (Blueprint $table) {
            if (Schema::hasColumn('reportes', 'id_tipo_reporte')) {
                $table->dropForeign(['id_tipo_reporte']);
                $table->dropColumn('id_tipo_reporte');
            }
        });
    }
};
