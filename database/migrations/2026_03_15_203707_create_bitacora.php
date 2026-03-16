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
        Schema::create('bitacora', function (Blueprint $table) {
            $table->id();

            $table->foreignId('id_usuario')
                ->constrained('usuarios')
                ->cascadeOnDelete();
            $table->foreignId('id_fraccionamiento')
                ->constrained('fraccionamientos')
                ->cascadeOnDelete();
            $table->foreignId('id_accion')
                ->constrained('acciones')
                ->cascadeOnDelete();

            $table->text('descripcion')->nullable(); // detalle de lo que hizo
            // $table->string('ip')->nullable();        // ip desde donde lo hizo
            $table->datetime('fecha')->useCurrent();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bitacora');
    }
};
