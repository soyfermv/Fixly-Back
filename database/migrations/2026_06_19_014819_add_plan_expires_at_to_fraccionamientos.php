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
        if (!Schema::hasColumn('fraccionamientos', 'plan_expires_at')) {
            Schema::table('fraccionamientos', function (Blueprint $table) {
                $table->timestamp('plan_expires_at')->nullable()->after('id_plan');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('fraccionamientos', 'plan_expires_at')) {
            Schema::table('fraccionamientos', function (Blueprint $table) {
                $table->dropColumn('plan_expires_at');
            });
        }
    }
};
