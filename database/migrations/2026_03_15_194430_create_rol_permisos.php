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
        if (!Schema::hasTable('roles_permisos')) {
        Schema::create('roles_permisos', function (Blueprint $table) {
                    $table->id();
                    $table->foreignId('id_rol')
                        ->constrained('roles')
                        ->cascadeOnDelete();
                    $table->foreignId('id_permiso')
                        ->constrained('permisos')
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
        Schema::dropIfExists('roles_permisos');
    }
};
