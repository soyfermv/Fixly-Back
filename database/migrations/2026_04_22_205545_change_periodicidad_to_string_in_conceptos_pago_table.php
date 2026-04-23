<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up()
    {
        Schema::table('concepto_pago', function (Blueprint $table) {
            // Esto quita el ENUM y lo vuelve un string normal de 50 caracteres
            $table->string('periodicidad', 50)->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('conceptos_pago', function (Blueprint $table) {
            //
        });
    }
};