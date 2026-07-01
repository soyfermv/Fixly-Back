<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ConceptoPagoSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Schema::disableForeignKeyConstraints();
        DB::table('concepto_pago')->truncate();
        Schema::enableForeignKeyConstraints();

        DB::table('concepto_pago')->insert([
            'id_fraccionamiento' => null,
            'nombre' => 'Comisión por gestion de reporte',
            'descripcion' => 'Comisión generada por la gestión del reporte emitido.',
            'monto_base' => 0.00,
            'periodicidad' => 'único',
            'dias_gracia' => 5,
            'recargo' => 0.00,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}