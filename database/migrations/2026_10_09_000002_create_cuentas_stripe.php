<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('cuentas_stripe', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_fraccionamiento')->constrained('fraccionamientos');
            $table->boolean('livemode');
            $table->uuid('clave')->unique();
            $table->string('stripe_account_id')->nullable()->unique();
            $table->boolean('charges_enabled')->default(false);
            $table->boolean('payouts_enabled')->default(false);
            $table->boolean('details_submitted')->default(false);
            $table->json('requirements')->nullable();
            $table->timestamp('sincronizado_at')->nullable();
            $table->timestamps();
            $table->unique(['id_fraccionamiento', 'livemode']);
        });
    }
    public function down(): void { Schema::dropIfExists('cuentas_stripe'); }
};
