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
        if (!Schema::hasTable('lotes_usuarios')) {
        Schema::create('lotes_usuarios', function (Blueprint $table) {
            $table->id();

            $table->foreignId('id_lote')
                ->constrained('lotes')
                ->cascadeOnDelete();
            $table->foreignId('id_usuario')
                ->constrained('usuarios')
                ->cascadeOnDelete();
            $table->foreignId('id_tipo_residente')
                ->constrained('tipos_residente');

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
        Schema::dropIfExists('lotes_usuarios');
    }
};
