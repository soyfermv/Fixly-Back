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
        if (!Schema::hasTable('lotes')) {
        Schema::create('lotes', function (Blueprint $table) {
            $table->id();

            $table->string('numero');
            $table->string('manzana')->nullable();

            $table->foreignId('id_statuslote')
                ->constrained('status_lote')
                ->cascadeOnDelete();
            $table->foreignId('id_fraccionamiento')
                ->constrained('fraccionamientos')
                ->cascadeOnDelete();

            $table->boolean('tiene_adeudo')->default(false);
            $table->text('coordenadas')->nullable();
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
        Schema::dropIfExists('lotes');
    }
};
