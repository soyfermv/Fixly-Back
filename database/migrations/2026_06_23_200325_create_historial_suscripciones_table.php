<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('historial_suscripciones')) {
            Schema::create('historial_suscripciones', function (Blueprint $table) {
                $table->id();
                $table->foreignId('id_fraccionamiento')->constrained('fraccionamientos')->onDelete('cascade');
                $table->foreignId('id_suscripcion')->constrained('suscripciones')->onDelete('cascade');
                $table->unsignedBigInteger('id_plan_anterior')->nullable();
                $table->unsignedBigInteger('id_plan_nuevo');
                $table->enum('tipo_cambio', [
                    'alta',
                'upgrade',
                'downgrade',
                'renovacion',
                'cancelacion',
                'reactivacion'
            ]);
            $table->date('fecha_inicio_nueva');
            $table->date('fecha_vencimiento_nueva');
            $table->string('motivo')->nullable();
            $table->unsignedBigInteger('id_usuario_accion')->nullable(); // admin que hizo el cambio
            $table->timestamps();

            $table->foreign('id_plan_anterior')->references('id')->on('planes')->onDelete('set null');
            $table->foreign('id_plan_nuevo')->references('id')->on('planes')->onDelete('restrict');
            $table->foreign('id_usuario_accion')->references('id')->on('usuarios')->onDelete('set null');
        });
    }
    }

    public function down(): void
    {
        Schema::dropIfExists('historial_suscripciones');
    }
};