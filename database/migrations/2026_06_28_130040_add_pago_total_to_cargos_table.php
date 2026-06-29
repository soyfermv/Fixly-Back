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
        if (!Schema::hasColumn('cargos', 'pago_total')) {
            Schema::table('cargos', function (Blueprint $table) {
                $table->decimal('pago_total', 10, 2)->after('monto')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('cargos', 'pago_total')) {
            Schema::table('cargos', function (Blueprint $table) {
                $table->dropColumn('pago_total');
            });
        }
    }
};

