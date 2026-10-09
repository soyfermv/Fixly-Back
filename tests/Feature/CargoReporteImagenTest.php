<?php

namespace Tests\Feature;

use App\Models\{Cargo, Fraccionamiento, Reporte, Rol, TipoReporte, Usuario, SeguimientoReporte};
use App\Services\CargoReporteService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CargoReporteImagenTest extends TestCase
{
    use RefreshDatabase;

    private Reporte $reporte;

    protected function setUp(): void
    {
        parent::setUp();
        $fracc = Fraccionamiento::create(['nombre' => 'Prueba', 'activo' => true]);
        $rol = Rol::create(['nombre' => 'Administrador', 'descripcion' => 'Prueba']);
        $usuario = Usuario::create([
            'nombre' => 'Prueba', 'email' => 'imagen@example.com', 'password' => 'password',
            'id_fraccionamiento' => $fracc->id, 'id_rol' => $rol->id, 'activo' => true,
        ]);
        Sanctum::actingAs($usuario);
        $tipo = TipoReporte::create([
            'nombre' => 'Electricidad', 'descripcion' => 'Prueba', 'comision' => 80,
            'recargo' => 16, 'dias_vencimiento' => 10, 'activo' => true,
        ]);
        $this->reporte = Reporte::create([
            'id_usuario' => $usuario->id, 'id_fraccionamiento' => $fracc->id,
            'id_tipo_reporte' => $tipo->id, 'titulo' => 'Prueba', 'descripcion' => 'Prueba',
            'fecha_reporte' => now(), 'estatus' => 'abierto', 'activo' => true,
            'imagen' => 'reportes/original.jpg',
        ]);
    }

    private function seguimiento(string $estatus)
    {
        return $this->postJson('/api/seguimiento-reporte', [
            'id_reporte' => $this->reporte->id, 'comentario' => 'Actualización', 'estatus' => $estatus,
        ]);
    }

    public function test_imagen_original_genera_cargo_al_resolver(): void
    {
        $this->seguimiento('en_proceso')->assertCreated();
        $this->assertDatabaseCount('cargos', 0);
        $this->seguimiento('resuelto')->assertCreated();
        $cargo = Cargo::sole();
        $this->assertSame('80.00', $cargo->monto);
        $this->assertSame('16.00', $cargo->monto_recargo);
        $this->assertEquals($this->reporte->id_fraccionamiento, $cargo->conceptoPago->id_fraccionamiento);
        $this->seguimiento('resuelto')->assertCreated();
        $this->assertDatabaseCount('cargos', 1);
    }

    public function test_imagen_solo_en_seguimiento_no_genera_cargo(): void
    {
        $this->reporte->update(['imagen' => null]);
        SeguimientoReporte::create([
            'id_reporte' => $this->reporte->id, 'id_usuario' => $this->reporte->id_usuario,
            'id_fraccionamiento' => $this->reporte->id_fraccionamiento,
            'comentario' => 'Evidencia', 'estatus' => 'en_proceso',
            'imagen' => 'seguimientos/evidencia.jpg', 'fecha_actualizacion' => now(),
        ]);
        $this->seguimiento('resuelto')->assertCreated();
        $this->assertDatabaseCount('cargos', 0);
        $this->putJson('/api/reportes/'.$this->reporte->id, ['estatus' => 'abierto'])->assertOk();
        $this->putJson('/api/reportes/'.$this->reporte->id, ['estatus' => 'resuelto'])->assertOk();
        $this->assertDatabaseCount('cargos', 0);
    }

    public function test_actualizar_reporte_directamente_genera_cargo(): void
    {
        $this->putJson('/api/reportes/'.$this->reporte->id, ['estatus' => 'resuelto'])->assertOk();
        $this->assertDatabaseCount('cargos', 1);
        $this->putJson('/api/reportes/'.$this->reporte->id, ['estatus' => 'resuelto'])->assertOk();
        $this->assertDatabaseCount('cargos', 1);
    }

    public function test_fallo_al_generar_cargo_revierte_seguimiento_y_estado(): void
    {
        $mock = \Mockery::mock(CargoReporteService::class);
        $mock->shouldReceive('generar')->once()->andThrow(new \RuntimeException('Fallo simulado'));
        $this->app->instance(CargoReporteService::class, $mock);
        $this->seguimiento('resuelto')->assertStatus(500);
        $this->assertSame('abierto', $this->reporte->fresh()->estatus);
        $this->assertDatabaseCount('seguimiento_reporte', 0);
        $this->assertDatabaseCount('cargos', 0);
    }

    public function test_reabrir_y_resolver_no_duplica_cargo(): void
    {
        $this->seguimiento('resuelto')->assertCreated();
        $this->seguimiento('abierto')->assertCreated();
        $this->putJson('/api/reportes/'.$this->reporte->id, ['estatus' => 'resuelto'])->assertOk();
        $this->assertDatabaseCount('cargos', 1);
        $cargo = Cargo::sole();
        $this->assertSame($this->reporte->id, $cargo->id_reporte);
        $this->assertSame('80.00', $cargo->pago_total);
        $this->assertSame(now()->addDays(10)->toDateString(), $cargo->fecha_vencimiento->toDateString());
    }
}
