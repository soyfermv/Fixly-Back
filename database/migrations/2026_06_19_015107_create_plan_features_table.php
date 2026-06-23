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
        if (!Schema::hasTable('plan_features')) {
            Schema::create('plan_features', function (Blueprint $table) {
                $table->id();
                $table->foreignId('id_plan')
                      ->constrained('planes')
                      ->onDelete('cascade');
                $table->foreignId('id_feature')
                      ->constrained('features')
                      ->onDelete('cascade');
                $table->string('value', 20);
                // "true"/"false" para boolean, "30"/"80"/"-1" para limit
                $table->unique(['id_plan', 'id_feature']);
                $table->timestamps();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('plan_features')) {
            Schema::dropIfExists('plan_features');
        }
    }
};
