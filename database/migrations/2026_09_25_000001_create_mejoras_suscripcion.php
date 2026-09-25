<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mejoras_suscripcion', function (Blueprint $table) {
            $table->id();
            $table->uuid('clave')->unique();
            $table->foreignId('id_checkout')->constrained('checkouts_suscripcion')->restrictOnDelete();
            $table->foreignId('id_fraccionamiento')->constrained('fraccionamientos')->cascadeOnDelete();
            $table->foreignId('id_plan_anterior')->constrained('planes')->restrictOnDelete();
            $table->foreignId('id_plan')->constrained('planes')->restrictOnDelete();
            $table->foreignId('id_usuario')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->string('estado')->default('cotizada');
            $table->json('datos');
            $table->string('stripe_invoice_id')->nullable()->unique();
            $table->timestamp('expira_at');
            $table->timestamp('enviado_at')->nullable();
            $table->timestamps();
            $table->index(['id_checkout', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mejoras_suscripcion');
    }
};
