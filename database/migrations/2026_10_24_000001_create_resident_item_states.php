<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('resident_item_states', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_usuario')->constrained('usuarios')->cascadeOnDelete();
            $table->string('tipo', 10);
            $table->unsignedBigInteger('item_id');
            $table->boolean('archivado')->default(false);
            $table->timestamp('recordar_en')->nullable();
            $table->timestamps();
            $table->unique(['id_usuario', 'tipo', 'item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('resident_item_states');
    }
};
