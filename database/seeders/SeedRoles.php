<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;


class SeedRoles extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::table('roles')->insert([
            ['nombre' => 'Administrador', 'descripcion' => 'Control total del fraccionamiento',"created_at" => now(), "updated_at" => now()   ],
            ['nombre' => 'Residente',     'descripcion' => 'Acceso a su cuenta y pagos',"created_at" => now(), "updated_at" => now()   ],
            ['nombre' => 'Vigilante',     'descripcion' => 'Acceso a su cuenta y pagos',"created_at" => now(), "updated_at" => now()   ]]);
        }
}
