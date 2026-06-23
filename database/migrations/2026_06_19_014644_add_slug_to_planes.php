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
        if (!Schema::hasColumn('planes', 'slug')) {
            Schema::table('planes', function (Blueprint $table) {
                $table->string('slug', 50)->unique()->after('nombre');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('planes', 'slug')) {
            Schema::table('planes', function (Blueprint $table) {
                $table->dropColumn('slug');
            });
        }
    }
};
