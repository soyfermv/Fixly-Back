<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('reportes', function (Blueprint $table) {
            $table->decimal('comision_importe', 12, 2)->nullable();
            $table->timestamp('comision_aceptada_at')->nullable();
        });
    }
    public function down(): void
    {
        Schema::table('reportes', fn (Blueprint $table) => $table->dropColumn(['comision_importe', 'comision_aceptada_at']));
    }
};
