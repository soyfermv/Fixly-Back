<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('reportes_ocultos', function (Blueprint $table) {
            $table->foreignId('id_usuario')->constrained('usuarios')->cascadeOnDelete();
            $table->foreignId('id_reporte')->constrained('reportes')->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->primary(['id_usuario', 'id_reporte']);
        });
    }

    public function down(): void { Schema::dropIfExists('reportes_ocultos'); }
};
