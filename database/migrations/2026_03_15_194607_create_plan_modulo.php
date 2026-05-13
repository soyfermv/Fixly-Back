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
        if (!Schema::hasTable('plan_modulo')) {
        Schema::create('plan_modulo', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_plan')
                ->constrained('planes')
                ->cascadeOnDelete();
            $table->foreignId('id_modulo')
                ->constrained('modulos')
                ->cascadeOnDelete();
            $table->timestamps();
        });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('plan_modulo');
    }
};
