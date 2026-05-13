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
        if (!Schema::hasTable('pagos')) {
        Schema::create('pagos', function (Blueprint $table) {
            $table->id();

            $table->foreignId('id_cargo')
                ->constrained('cargos')
                ->cascadeOnDelete();
            $table->foreignId('id_usuario')
                ->constrained('usuarios')
                ->cascadeOnDelete();
            $table->foreignId('id_fraccionamiento')
                ->constrained('fraccionamientos')
                ->cascadeOnDelete();

            $table->decimal('monto', 10, 2);
            $table->datetime('fecha_pago')->useCurrent();
            $table->string('metodo_pago')->nullable(); // efectivo, transferencia, tarjeta
            $table->string('referencia')->nullable();  // folio o comprobante
            $table->string('email')->nullable();       // correo de confirmación

            // Sin FK, solo un string
            $table->enum('estatus', ['pendiente', 'pagado', 'vencido', 'cancelado'])
                ->default('pendiente');

            $table->timestamps();
        });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pagos');
    }
};
