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
        if (!Schema::hasTable('seguimiento_reporte')) {
        Schema::create('seguimiento_reporte', function (Blueprint $table) {
            $table->id();

            $table->foreignId('id_reporte')
                ->constrained('reportes')
                ->cascadeOnDelete();
            $table->foreignId('id_usuario')
                ->constrained('usuarios')
                ->cascadeOnDelete();
            $table->foreignId('id_fraccionamiento')
                ->constrained('fraccionamientos')
                ->cascadeOnDelete();
            $table->enum('estatus', [
                'abierto',
                'en_proceso',
                'resuelto',
                'cerrado',
                'cancelado'
            ])->default('abierto');

            $table->text('comentario')->nullable();
            $table->string('imagen')->nullable();       // evidencia del seguimiento
            $table->datetime('fecha_actualizacion')->useCurrent();

            $table->timestamps();
        });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('seguimiento_reporte');
    }
};
