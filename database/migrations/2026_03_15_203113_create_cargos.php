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

            // 🚀 CAMBIO CRÍTICO: Agregamos ->nullable() y ->nullOnDelete()
            // Esto permite que los cargos de "reportes" existan sin un concepto tradicional
            // y que si borras un concepto, el historial de pagos no se elimine.
            $table->foreignId('id_concepto_pago')
                ->nullable() 
                ->constrained('concepto_pago')
                ->nullOnDelete();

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
            
            // 🚀 AJUSTE: Subimos a (10, 2) para evitar errores si el recargo es alto
            $table->decimal('monto_recargo', 10, 2)->default(0);
            
            // 🚀 ORIGEN: 'periodico' es el default para que tu Job lo reconozca
            $table->string('origen', 50)->default('periodico');
            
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