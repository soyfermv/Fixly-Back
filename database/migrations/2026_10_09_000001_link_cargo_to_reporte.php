<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('cargos', function (Blueprint $table) {
            $table->foreignId('id_reporte')->nullable()->unique()->constrained('reportes')->nullOnDelete();
        });
    }
    public function down(): void {
        Schema::table('cargos', function (Blueprint $table) {
            $table->dropForeign(['id_reporte']);
            $table->dropUnique(['id_reporte']);
            $table->dropColumn('id_reporte');
        });
    }
};
