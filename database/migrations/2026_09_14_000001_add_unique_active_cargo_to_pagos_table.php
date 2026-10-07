<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('pagos', 'id_cargo_activo')) {
            Schema::table('pagos', function (Blueprint $table) {
                $table->unsignedBigInteger('id_cargo_activo')
                    ->nullable()
                    ->virtualAs('CASE WHEN activo IS TRUE THEN id_cargo ELSE NULL END');
                $table->unique('id_cargo_activo', 'pagos_unico_cargo_activo');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('pagos', 'id_cargo_activo')) {
            Schema::table('pagos', function (Blueprint $table) {
                $table->dropUnique('pagos_unico_cargo_activo');
                $table->dropColumn('id_cargo_activo');
            });
        }
    }
};
