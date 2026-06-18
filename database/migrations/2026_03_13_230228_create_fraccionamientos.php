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
        if (!Schema::hasTable('fraccionamientos')) {
    Schema::create('fraccionamientos', function (Blueprint $table) {
            $table->id();

            $table->string('nombre');
            // plan contratado
            $table->foreignId('id_plan')
                ->nullable()
                ->constrained('planes')
                ->cascadeOnDelete();
            
            // ubicación — se llena automático con API del SAT por CP
            $table->string('codigo_postal', 10)->nullable();
            $table->string('estado')->nullable();
            $table->string('municipio')->nullable();
            $table->string('colonia')->nullable();
            $table->string('calle')->nullable();
            $table->string('num_exterior', 20)->nullable();

            // contacto
            $table->string('telefono_contacto')->nullable();
             $table->string('telefono_emergencia')->nullable();
            $table->string('email_contacto')->nullable();

            // sistema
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
        Schema::dropIfExists('fraccionamientos');
    }
};
