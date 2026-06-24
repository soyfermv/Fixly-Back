<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('pagos_suscripcion')) {
            Schema::create('pagos_suscripcion', function (Blueprint $table) {
                $table->id();
                $table->foreignId('id_suscripcion')->constrained('suscripciones')->onDelete('cascade');
                $table->foreignId('id_fraccionamiento')->constrained('fraccionamientos')->onDelete('cascade');
                $table->foreignId('id_plan')->constrained('planes')->onDelete('restrict');
                $table->decimal('monto', 10, 2);
                $table->string('moneda', 3)->default('MXN');
                $table->date('periodo_inicio');
            $table->date('periodo_fin');
            $table->enum('estado', ['pagado', 'fallido', 'reembolsado', 'pendiente'])->default('pendiente');
            $table->string('stripe_payment_intent_id')->nullable()->unique();
            $table->string('stripe_invoice_id')->nullable()->unique();
            $table->timestamp('fecha_pago')->nullable(); // null si aún no se confirma
            $table->text('detalle_error')->nullable();   // motivo si estado = fallido
            $table->timestamps();
        });
    }
    }

    public function down(): void
    {
        Schema::dropIfExists('pagos_suscripcion');
    }
};