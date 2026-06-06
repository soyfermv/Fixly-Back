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
        if (!Schema::hasTable('lote_concepto')) {
        Schema::create('lote_concepto', function (Blueprint $table) {
            $table->id();
            // Relación con el lote
            $table->foreignId('id_lote')->references('id')->on('lotes')->onDelete('cascade');
            // Relación con el concepto de pago (Mantenimiento, Agua, etc.)
            $table->foreignId('id_concepto_pago')->references('id')->on('concepto_pago')->onDelete('cascade');
            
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
        Schema::dropIfExists('lote_concepto');
    }
};