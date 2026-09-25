<?php

namespace Database\Seeders;

use App\Models\ConceptoPago;
use App\Models\Fraccionamiento;
use Illuminate\Database\Seeder;

class ConceptoPagoSeeder extends Seeder
{
    public function run(): void
    {
        // Conserva los conceptos existentes y crea solo los que faltan.
        foreach (Fraccionamiento::query()->lazyById() as $fraccionamiento) {
            ConceptoPago::paraReportes($fraccionamiento->id);
        }
    }
}
