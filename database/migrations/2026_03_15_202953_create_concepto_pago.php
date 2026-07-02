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
        if (!Schema::hasTable('concepto_pago')) {
        Schema::create('concepto_pago', function (Blueprint $table) {
            $table->id();

            $table->string('nombre');
            $table->text('descripcion')->nullable();
            $table->decimal('monto_base', 10, 2)->default(0);
            $table->enum('periodicidad', [
                'mensual',
                'bimestral',
                'trimestral',
                'anual',
                'unico'
            ])->nullable();
            $table->integer('dia_cobro')->nullable();
            $table->decimal('recargo', 5, 2)->default(0);
            $table->integer('dias_gracia')->default(0);
            $table->foreignId('id_fraccionamiento')->nullable()->constrained('fraccionamientos')->onDelete('cascade');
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
        Schema::dropIfExists('concepto_pago');
    }
};
