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
        if (!Schema::hasColumn('fraccionamientos', 'plano_imagen')) {
            Schema::table('fraccionamientos', function (Blueprint $table) {
                $table->string('plano_imagen')->nullable()->after('nombre');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('fraccionamientos', 'plano_imagen')) {
            Schema::table('fraccionamientos', function (Blueprint $table) {
                $table->dropColumn('plano_imagen');
            });
        }
    }
};
