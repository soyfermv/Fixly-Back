<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class TipoReporteSeeder extends Seeder
{
    public function run(): void
    {
        // Desactivar verificación de llaves foráneas para cualquier motor DB (MySQL/PostgreSQL)
        Schema::disableForeignKeyConstraints();

        // Limpiar la tabla
        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'pgsql') {
            DB::statement('TRUNCATE TABLE tipo_reporte RESTART IDENTITY CASCADE;');
        } else {
            DB::table('tipo_reporte')->truncate();
        }

        Schema::enableForeignKeyConstraints();

        $tipos = [
            ['nombre' => 'Plomería menor',    'descripcion' => 'Grifo, fuga pequeña',       'comision' => 100.00, 'recargo' => 20.00, 'dias_vencimiento' => 10],
            ['nombre' => 'Plomería mayor',    'descripcion' => 'Tubería rota, drenaje',     'comision' => 300.00, 'recargo' => 60.00, 'dias_vencimiento' => 20],
            ['nombre' => 'Electricidad',      'descripcion' => 'Apagadores, contactos',     'comision' => 80.00,  'recargo' => 16.00, 'dias_vencimiento' => 10],
            ['nombre' => 'Drenaje/Desazolve', 'descripcion' => 'Tapado o desbordado',       'comision' => 200.00, 'recargo' => 40.00, 'dias_vencimiento' => 15],
            ['nombre' => 'Jardinería',        'descripcion' => 'Poda, áreas verdes',        'comision' => 120.00, 'recargo' => 24.00, 'dias_vencimiento' => 15],
            ['nombre' => 'Alumbrado público', 'descripcion' => 'Foco o poste dañado',       'comision' => 80.00,  'recargo' => 16.00, 'dias_vencimiento' => 10],
            ['nombre' => 'Daño en barda',     'descripcion' => 'Muro roto o vandalizado',   'comision' => 150.00, 'recargo' => 30.00, 'dias_vencimiento' => 20],
            ['nombre' => 'Área común',        'descripcion' => 'Alberca, gimnasio, salón',  'comision' => 200.00, 'recargo' => 40.00, 'dias_vencimiento' => 15],
        ];

        foreach ($tipos as $tipo) 
        {
            DB::table('tipo_reporte')->insert([
                ...$tipo,
                'activo'     => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
