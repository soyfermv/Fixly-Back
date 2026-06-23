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
        if (!Schema::hasColumn('plan_modulo', 'value')) {
            Schema::table('plan_modulo', function (Blueprint $table) {
                $table->string('value', 20)->nullable()->after('id_modulo');
                // null = acceso simple on/off (comportamiento anterior)
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('plan_modulo', 'value')) {
            Schema::table('plan_modulo', function (Blueprint $table) {
                $table->dropColumn('value');
            });
        }
    }
};
