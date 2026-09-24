<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('pagos', 'activo')) {
            Schema::table('pagos', function (Blueprint $table) {
                $table->boolean('activo')->default(true)->after('estatus');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('pagos', 'activo')) {
            Schema::table('pagos', function (Blueprint $table) {
                $table->dropColumn('activo');
            });
        }
    }
};
