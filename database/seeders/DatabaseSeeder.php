<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Database\Seeders\SeedRoles;
use Database\Seeders\SeedPermisos;
use Database\Seeders\TipoResidenteSeeder;
use Database\Seeders\EstatusLoteSeeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     * comando para ejecutar seeders
     * php artisan db:seed
     */
    public function run(): void
    {
        $this->call([
            // Aquí puedes agregar otros seeders si los tienes
            SeedRoles::class,
            SeedPermisos::class,
            TipoResidenteSeeder::class,
            EstatusLoteSeeder::class,
            SeederModulos::class,
        ]);
    }
}
