<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usuarios', function (Blueprint $table) {
            // Las cuentas existentes no tienen una aceptación registrada.
            $table->timestamp('terminos_aceptados_at')->nullable();
            $table->timestamp('privacidad_aceptada_at')->nullable();
            $table->string('terminos_version', 64)->nullable();
            $table->string('privacidad_version', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('usuarios', function (Blueprint $table) {
            $table->dropColumn(['terminos_aceptados_at', 'privacidad_aceptada_at', 'terminos_version', 'privacidad_version']);
        });
    }
};