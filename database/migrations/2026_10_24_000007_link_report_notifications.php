<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('notificaciones', function (Blueprint $table) {
            $table->foreignId('id_reporte')->nullable()->constrained('reportes')->nullOnDelete();
            $table->string('categoria_reporte', 30)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('notificaciones', function (Blueprint $table) {
            $table->dropConstrainedForeignId('id_reporte');
            $table->dropColumn('categoria_reporte');
        });
    }
};
