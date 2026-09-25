<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fraccionamientos', function (Blueprint $table) {
            $table->string('stripe_billing_customer_id')->nullable()->unique();
        });
        Schema::table('suscripciones', function (Blueprint $table) {
            $table->string('stripe_status')->nullable();
            $table->timestamp('paid_until')->nullable();
        });
        Schema::create('checkouts_suscripcion', function (Blueprint $table) {
            $table->id();
            $table->uuid('clave')->unique();
            $table->foreignId('id_fraccionamiento')->constrained('fraccionamientos')->cascadeOnDelete();
            $table->foreignId('id_plan')->constrained('planes')->restrictOnDelete();
            $table->string('stripe_session_id')->nullable()->unique();
            $table->string('stripe_subscription_id')->nullable()->unique();
            $table->string('estado')->default('pendiente');
            $table->unsignedBigInteger('monto_centavos');
            $table->json('parametros');
            $table->timestamp('expira_at');
            $table->timestamps();
            $table->index(['id_fraccionamiento', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('checkouts_suscripcion');
        Schema::table('suscripciones', fn (Blueprint $table) => $table->dropColumn(['stripe_status', 'paid_until']));
        Schema::table('fraccionamientos', function (Blueprint $table) {
            $table->dropUnique(['stripe_billing_customer_id']);
            $table->dropColumn('stripe_billing_customer_id');
        });
    }
};
