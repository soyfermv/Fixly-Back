<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notificaciones', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('id_usuario');   // residente que recibe la notif
            $table->string('tipo');                      // "reporte" | "aviso" | "pago"
            $table->string('titulo');
            $table->text('descripcion');
            $table->boolean('leida')->default(false);
            // Opcionales según tipo
            $table->string('estado_reporte')->nullable(); // pendiente|en_proceso|resuelto|rechazado
            $table->decimal('monto_pago', 10, 2)->nullable();
            $table->timestamps();

            $table->foreign('id_usuario')->references('id')->on('usuarios')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notificaciones');
    }
};