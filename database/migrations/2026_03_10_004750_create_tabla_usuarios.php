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
    Schema::create('usuarios', function (Blueprint $table) {

            $table->id();

            // relación multi tenant(para saber a que fraccionamiento pertenece el usuario)
                $table->foreignId('fraccionamiento_id')
                    ->constrained('fraccionamientos')
                    ->cascadeOnDelete();

            // datos personales
            $table->string('nombre');
            $table->string('apellido_paterno')->nullable();
            $table->string('apellido_materno')->nullable();
            $table->string('telefono',20)->nullable();

            // login
            $table->string('email')->unique();
            //$table->timestamp('email_verified_at')->nullable();
            $table->string('password');

            // rol del usuario
            $table->string('role')->default('residente');

            // relación con lote (para saber si el usuario es propietario de algun lote)
            $table->foreignId('lote_id')->nullable()->constrained()->nullOnDelete();

            // estado del usuario
            $table->boolean('activo')->default(true);

            // token login
            $table->rememberToken();

            $table->timestamps();
        });
    }


    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('usuarios');
    }
};
