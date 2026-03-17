<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TipoResidenteSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::table('tipos_residente')->insert([
            ['nombre' => 'Propietario', 'activo' => true],
            ['nombre' => 'Inquilino',   'activo' => true],
            ['nombre' => 'Familiar',    'activo' => true],
        ]);
    }
}
