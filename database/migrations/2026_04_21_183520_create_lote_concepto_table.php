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
        Schema::create('lote_concepto', function (Blueprint $table) {
            $table->id();
            // Relación con el lote
            $table->foreignId('id_lote')->constrained('lotes')->onDelete('cascade');
            // Relación con el concepto de pago (Mantenimiento, Agua, etc.)
            $table->foreignId('id_concepto_pago')->constrained('concepto_pago')->onDelete('cascade');
            
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lote_concepto');
    }
};