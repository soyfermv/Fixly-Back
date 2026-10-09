<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('intentos_pago_stripe', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_cargo')->constrained('cargos');
            $table->uuid('clave')->unique();
            $table->boolean('livemode');
            $table->boolean('legacy')->default(false);
            $table->string('stripe_account_id')->nullable();
            $table->string('stripe_payment_intent_id')->nullable()->unique();
            $table->unsignedBigInteger('importe_centavos');
            $table->string('moneda', 3)->default('mxn');
            $table->string('email_recibo')->nullable();
            $table->string('estatus')->default('creando');
            $table->timestamps();
            $table->index(['id_cargo', 'livemode']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('intentos_pago_stripe');
    }
};
