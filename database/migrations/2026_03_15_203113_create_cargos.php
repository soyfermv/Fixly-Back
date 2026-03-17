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
        Schema::create('cargos', function (Blueprint $table) {
            $table->id();

            $table->foreignId('id_concepto_pago')
                ->constrained('concepto_pago')
                ->cascadeOnDelete();
            $table->foreignId('id_lote')
                ->constrained('lotes')
                ->cascadeOnDelete();
            $table->foreignId('id_usuario')
                ->constrained('usuarios')
                ->cascadeOnDelete();
            $table->foreignId('id_fraccionamiento')
                ->constrained('fraccionamientos')
                ->cascadeOnDelete();

            $table->decimal('monto', 10, 2)->default(0);
            $table->decimal('monto_recargo', 5, 2)->default(0);
            $table->datetime('fecha_emision')->useCurrent();
            $table->date('fecha_vencimiento');

            // pendiente, pagado, vencido, cancelado
            $table->enum('estatus', ['pendiente', 'pagado', 'vencido', 'cancelado'])
                ->default('pendiente');

            $table->boolean('activo')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cargos');
    }
};
