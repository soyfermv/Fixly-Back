<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;



class PlanesSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::table('planes')->insert([
            [
                'nombre' => 'Plan Básico',
                'descripcion' => 'Acceso a servicios básicos y soporte limitado.',
                'precio' => 0,
                'max_lotes' => 10,
                'max_usuarios' => 25,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'nombre' => 'Plan Estándar',
                'descripcion' => 'Incluye servicios adicionales y soporte prioritario.',
                'precio' => 1000.00,
                'max_lotes' => 50,
                'max_usuarios' => 500,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'nombre' => 'Plan Premium',
                'descripcion' => 'Acceso completo a todos los servicios y soporte 24/7.',
                'precio' => 2000.00,
                'max_lotes' => null, // sin límite
                'max_usuarios' => null, // sin límite
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }
}
