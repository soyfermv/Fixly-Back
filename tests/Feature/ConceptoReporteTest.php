<?php

namespace Tests\Feature;

use App\Models\ConceptoPago;
use App\Models\Fraccionamiento;
use Database\Seeders\ConceptoPagoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ConceptoReporteTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_conserva_conceptos_y_no_duplica_por_fraccionamiento(): void
    {
        $uno = Fraccionamiento::create(['nombre' => 'Uno', 'activo' => true]);
        $dos = Fraccionamiento::create(['nombre' => 'Dos', 'activo' => true]);
        $previo = ConceptoPago::create([
            'id_fraccionamiento' => $uno->id, 'nombre' => 'Comisión por gestion de reporte',
            'monto_base' => 150, 'periodicidad' => 'unico', 'activo' => false,
        ]);
        $otro = ConceptoPago::create([
            'id_fraccionamiento' => $uno->id, 'nombre' => 'Mantenimiento',
            'monto_base' => 500, 'periodicidad' => 'mensual',
        ]);
        $this->seed(ConceptoPagoSeeder::class);
        $this->seed(ConceptoPagoSeeder::class);
        $this->assertDatabaseCount('concepto_pago', 3);
        $this->assertSame($previo->id, ConceptoPago::paraReportes($uno->id)->id);
        $this->assertSame('150.00', $previo->fresh()->monto_base);
        $this->assertFalse($previo->fresh()->activo);
        $this->assertSame('500.00', $otro->fresh()->monto_base);
        $this->assertSame($dos->id, ConceptoPago::paraReportes($dos->id)->id_fraccionamiento);
    }

    public function test_fraccionamiento_nuevo_obtiene_su_concepto_sin_ejecutar_seeder(): void
    {
        $fracc = Fraccionamiento::create(['nombre' => 'Nuevo', 'activo' => true]);
        $concepto = ConceptoPago::paraReportes($fracc->id);
        $this->assertSame($fracc->id, $concepto->id_fraccionamiento);
        $this->assertSame($concepto->id, ConceptoPago::paraReportes($fracc->id)->id);
        $this->assertDatabaseCount('concepto_pago', 1);
    }

    public function test_seeder_sin_fraccionamientos_no_crea_concepto_global(): void
    {
        $this->seed(ConceptoPagoSeeder::class);
        $this->assertDatabaseCount('concepto_pago', 0);
    }
}
