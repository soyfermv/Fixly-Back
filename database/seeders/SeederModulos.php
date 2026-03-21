<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SeederModulos extends Seeder
{
    public function run(): void
    {
        $modulos = [
            'Usuarios',
            'Roles',
            'Status',
            'Acciones',
            'Residentes',
            'Bitacora',
            'Avisos',
            'Permisos',
            'Planes',
            'Lotes',
            'Reportes',
            'Seguimiento',
            'Pagos',
            'Conceptos de pago',
            'Cargos',
        ];

        foreach ($modulos as $modulo) {
            DB::table('modulos')->insert([
                'nombre'      => $modulo,
                'descripcion' => 'Módulo de ' . $modulo,
                'activo'      => true,
                'created_at'  => now(),
                'updated_at'  => now(),
            ]);
        }
    }
}