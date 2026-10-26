<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('usuarios', fn (Blueprint $table) => $table->unsignedBigInteger('avisos_eliminados_hasta')->default(0));
    }

    public function down(): void
    {
        Schema::table('usuarios', fn (Blueprint $table) => $table->dropColumn('avisos_eliminados_hasta'));
    }
};
