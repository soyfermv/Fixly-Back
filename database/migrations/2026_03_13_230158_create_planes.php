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
        if (!Schema::hasTable('planes')) {
            Schema::create('planes', function (Blueprint $table) {
                $table->id();
                $table->string('nombre');                    // "Free", "Basic", "Pro"
                $table->text('descripcion')->nullable();
                $table->decimal('precio', 10, 2)->default(0); // 0 = gratuito
                $table->integer('max_lotes')->nullable();    // límite de lotes permitidos
                $table->integer('max_usuarios')->nullable(); // límite de usuarios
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
        Schema::dropIfExists('planes');
    }
};
