<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Database\Seeders\SeedRoles;
use Database\Seeders\SeedPermisos;
use Database\Seeders\TipoResidenteSeeder;
use Database\Seeders\EstatusLoteSeeder;
use Database\Seeders\SeederModulos;
use Database\Seeders\TipoReporteSeeder;
use Database\Seeders\ConceptoPagoSeeder;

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
            AddImagenPersonalizadaFeatureSeeder::class,
            SeedRoles::class,
            SeederModulos::class,
            SeedPermisos::class,
            PlanFeaturesSeeder::class,
            TipoResidenteSeeder::class,
            EstatusLoteSeeder::class,
            TipoReporteSeeder::class,
            ConceptoPagoSeeder::class,
        ]);
    }
}