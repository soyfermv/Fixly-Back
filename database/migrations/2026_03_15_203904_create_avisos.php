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
        if (!Schema::hasTable('avisos')) {
        Schema::create('avisos', function (Blueprint $table) {
            $table->id();

            $table->foreignId('id_usuario')
                ->constrained('usuarios')
                ->cascadeOnDelete();
            $table->foreignId('id_fraccionamiento')
                ->constrained('fraccionamientos')
                ->cascadeOnDelete();

            $table->string('titulo');
            $table->text('descripcion');
            $table->datetime('fecha')->useCurrent();
            $table->datetime('fecha_expiracion')->nullable(); // cuándo deja de mostrarse

            $table->foreignId('id_rol')                      // a qué rol va dirigido
                ->nullable()
                ->constrained('roles')
                ->cascadeOnDelete();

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
        Schema::dropIfExists('avisos');
    }
};
