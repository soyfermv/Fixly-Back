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
        if (!Schema::hasTable('reportes')) {
        Schema::create('reportes', function (Blueprint $table) {
            $table->id();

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
            $table->foreignId('id_lote')       // opcional, porque a veces el reporte es general y no de un lote específico
                ->nullable()
                ->constrained('lotes')
                ->cascadeOnDelete();

            $table->string('titulo');          // breve descripción del problema
            $table->text('descripcion');        // detalle del problema
            $table->date('fecha_reporte')->useCurrent();
            $table->string('imagen')->nullable();      // foto del problema

            $table->boolean('activo')->default(true);
            $table->timestamps();
        });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('reportes');
    }
};
