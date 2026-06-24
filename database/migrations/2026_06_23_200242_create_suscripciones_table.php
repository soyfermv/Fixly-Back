<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('suscripciones')) {
            Schema::create('suscripciones', function (Blueprint $table) {
                $table->id();
                $table->foreignId('id_fraccionamiento')->constrained('fraccionamientos')->onDelete('cascade');
                $table->foreignId('id_plan')->constrained('planes')->onDelete('restrict');
                $table->enum('estado', ['activa', 'vencida', 'cancelada', 'trial'])->default('activa');
                $table->date('fecha_inicio');
                $table->date('fecha_vencimiento');
                $table->date('trial_ends_at')->nullable();
                $table->boolean('renovacion_automatica')->default(true);
                $table->string('stripe_subscription_id')->nullable()->unique();
                $table->string('stripe_customer_id')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('suscripciones');
    }
};