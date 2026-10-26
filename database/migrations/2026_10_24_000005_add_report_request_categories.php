<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('reportes', function (Blueprint $table) {
            // Existing tickets keep their original billing behavior; never guess their category.
            $table->string('categoria', 24)->nullable();
            $table->string('ubicacion', 300)->nullable();
            $table->string('servicio_solicitado', 100)->nullable();
            $table->string('horario_preferido', 300)->nullable();
            $table->string('responsable_nombre', 150)->nullable();
            $table->string('presupuesto_estado', 24)->nullable();
            $table->decimal('presupuesto_monto', 12, 2)->nullable();
            $table->text('presupuesto_detalle')->nullable();
            $table->unsignedInteger('presupuesto_version')->default(0);
            $table->timestamp('presupuesto_respondido_at')->nullable();
            $table->index(['id_fraccionamiento', 'categoria']);
        });
    }

    public function down(): void
    {
        Schema::table('reportes', function (Blueprint $table) {
            $table->dropIndex(['id_fraccionamiento', 'categoria']);
            $table->dropColumn(['categoria', 'ubicacion', 'servicio_solicitado', 'horario_preferido', 'responsable_nombre', 'presupuesto_estado', 'presupuesto_monto', 'presupuesto_detalle', 'presupuesto_version', 'presupuesto_respondido_at']);
        });
    }
};
