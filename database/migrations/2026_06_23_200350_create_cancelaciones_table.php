<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('cancelaciones')) {
            Schema::create('cancelaciones', function (Blueprint $table) {
                $table->id();
                $table->foreignId('id_suscripcion')->constrained('suscripciones')->onDelete('cascade');
                $table->foreignId('id_fraccionamiento')->constrained('fraccionamientos')->onDelete('cascade');
                $table->enum('motivo_categoria', [
                    'precio',
                    'funcionalidades',
                    'soporte',
                'proyecto_terminado',
                'cambio_plataforma',
                'otro'
            ]);
            $table->text('detalle')->nullable();
            $table->boolean('efectiva_al_vencer')->default(true); // false = cancelación inmediata
            $table->timestamp('fecha_cancelacion');              // cuando se solicitó
            $table->date('fecha_efectiva');                      // cuando entra en efecto
            $table->unsignedBigInteger('cancelado_por')->nullable();
            $table->timestamps();

            $table->foreign('cancelado_por')->references('id')->on('usuarios')->onDelete('set null');
        });
    }
    }

    public function down(): void
    {
        Schema::dropIfExists('cancelaciones');
    }
};