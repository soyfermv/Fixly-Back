<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class EstatusLoteSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::table('status_lote')->insert([
            ['nombre' => 'Disponible'],
            ['nombre' => 'Ocupado'],
            ['nombre' => 'Reservado'],
            ['nombre' => 'Inhabilitado'],
        ]);
    }
}
