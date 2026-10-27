<?php

namespace Tests\Feature;

use App\Models\{Aviso, Bitacora, Cargo, EstatusLote, Fraccionamiento, Lote, Pago, Reporte, Rol, SeguimientoReporte, Usuario};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AislamientoConsultasTest extends TestCase
{
    use RefreshDatabase;

    private array $fraccionamientos;

    protected function setUp(): void
    {
        parent::setUp();

        Rol::create(['nombre' => 'Administrador', 'descripcion' => 'Prueba']);
        EstatusLote::create(['nombre' => 'Activo']);
        $this->fraccionamientos = [
            $this->crearFraccionamiento('A', 100, 25, 'abierto'),
            $this->crearFraccionamiento('B', 1000, 200, 'resuelto'),
        ];
    }

    private function crearFraccionamiento(string $nombre, int $monto, int $pago, string $estatus): array
    {
        $fraccionamiento = Fraccionamiento::create(['nombre' => $nombre, 'activo' => true]);
        $usuario = Usuario::create([
            'nombre' => $nombre, 'email' => strtolower($nombre).'@example.test',
            'password' => 'ClaveDePrueba123!', 'id_rol' => 1,
            'id_fraccionamiento' => $fraccionamiento->id, 'activo' => true,
        ]);
        $datos = ['id_fraccionamiento' => $fraccionamiento->id, 'id_usuario' => $usuario->id];
        $lote = Lote::create([
            'id_fraccionamiento' => $fraccionamiento->id, 'numero' => $nombre,
            'id_statuslote' => 1, 'activo' => true,
        ]);
        $aviso = Aviso::create($datos + ['titulo' => $nombre, 'descripcion' => $nombre, 'fecha' => now()]);
        $bitacora = Bitacora::create($datos + ['descripcion' => $nombre, 'fecha' => now()]);
        $reporte = Reporte::create($datos + [
            'id_lote' => $lote->id, 'titulo' => $nombre, 'descripcion' => $nombre,
            'fecha_reporte' => '2026-01-10', 'estatus' => $estatus,
        ]);
        $reporte->forceFill(['created_at' => '2026-01-10 12:00:00'])->save();
        $seguimiento = SeguimientoReporte::create($datos + [
            'id_reporte' => $reporte->id, 'comentario' => $nombre, 'estatus' => $estatus,
        ]);
        $cargo = Cargo::create($datos + [
            'id_lote' => $lote->id, 'monto' => $monto, 'monto_recargo' => 0,
            'fecha_emision' => '2026-01-10', 'fecha_vencimiento' => '2026-01-20',
            'estatus' => 'pendiente', 'activo' => true,
        ]);
        Pago::create($datos + [
            'id_cargo' => $cargo->id, 'monto' => $pago, 'fecha_pago' => '2026-01-15',
            'estatus' => 'pagado', 'activo' => true,
        ]);

        return compact('usuario', 'lote', 'aviso', 'bitacora', 'reporte', 'seguimiento', 'monto', 'pago', 'estatus');
    }

    public function test_avisos_y_bitacora_solo_devuelven_el_fraccionamiento_autenticado(): void
    {
        foreach ($this->fraccionamientos as $indice => $propio) {
            $ajeno = $this->fraccionamientos[1 - $indice];
            Sanctum::actingAs($propio['usuario']);

            foreach (['avisos' => 'aviso', 'bitacoras' => 'bitacora'] as $ruta => $modelo) {
                $this->getJson('/api/'.$ruta.'?id_fraccionamiento='.$ajeno['usuario']->id_fraccionamiento)
                    ->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $propio[$modelo]->id);
            }
        }
    }

    public function test_reportes_por_lote_no_exponen_otro_fraccionamiento(): void
    {
        foreach ($this->fraccionamientos as $indice => $propio) {
            $ajeno = $this->fraccionamientos[1 - $indice];
            Sanctum::actingAs($propio['usuario']);

            $this->getJson('/api/reportes/lote/'.$propio['lote']->id)
                ->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $propio['reporte']->id);
            $this->getJson('/api/reportes/lote/'.$ajeno['lote']->id)
                ->assertOk()->assertExactJson([]);
        }
    }

    public function test_seguimientos_no_exponen_otro_fraccionamiento_por_listado_o_id(): void
    {
        foreach ($this->fraccionamientos as $indice => $propio) {
            $ajeno = $this->fraccionamientos[1 - $indice];
            Sanctum::actingAs($propio['usuario']);

            $this->getJson('/api/seguimiento-reporte?id_reporte='.$propio['reporte']->id)
                ->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $propio['seguimiento']->id);
            $this->getJson('/api/seguimiento-reporte?id_reporte='.$ajeno['reporte']->id)
                ->assertOk()->assertExactJson([]);
            $this->getJson('/api/seguimiento-reporte/'.$propio['seguimiento']->id)
                ->assertOk()->assertJsonPath('id', $propio['seguimiento']->id);
            $this->getJson('/api/seguimiento-reporte/'.$ajeno['seguimiento']->id)->assertNotFound();
        }
    }

    public function test_relaciones_inconsistentes_tampoco_exponen_lotes_o_reportes_ajenos(): void
    {
        [$propio, $ajeno] = $this->fraccionamientos;
        Sanctum::actingAs($propio['usuario']);

        $propio['reporte']->update(['id_lote' => $ajeno['lote']->id]);
        $propio['seguimiento']->update(['id_reporte' => $ajeno['reporte']->id]);

        $this->getJson('/api/reportes/lote/'.$ajeno['lote']->id)->assertOk()->assertExactJson([]);
        $this->getJson('/api/seguimiento-reporte?id_reporte='.$ajeno['reporte']->id)
            ->assertOk()->assertExactJson([]);
        $this->getJson('/api/seguimiento-reporte/'.$propio['seguimiento']->id)->assertNotFound();
    }

    public function test_dashboard_calcula_cada_agregado_solo_con_datos_del_fraccionamiento(): void
    {
        // Emular MONTH en SQLite para probar el aislamiento sin cambiar el SQL del dashboard.
        DB::connection()->getPdo()->sqliteCreateFunction('MONTH',
            static fn ($fecha) => (int) date('n', strtotime($fecha)), 1);

        foreach ($this->fraccionamientos as $indice => $propio) {
            $ajeno = $this->fraccionamientos[1 - $indice];
            Sanctum::actingAs($propio['usuario']);

            $this->getJson('/api/dashboard/2026?id_fraccionamiento='.$ajeno['usuario']->id_fraccionamiento)
                ->assertOk()
                ->assertJsonCount(12, 'finanzas')->assertJsonCount(12, 'reportes')
                ->assertJsonPath('finanzas.0.ingresos', $propio['pago'])
                ->assertJsonPath('finanzas.0.adeudos', $propio['monto'] - $propio['pago'])
                ->assertJsonPath('reportes.0.reportes', 1)
                ->assertJsonPath('reportes.1.reportes', 0)
                ->assertJsonPath('estadoReportes', [['name' => $propio['estatus'], 'value' => 1]])
                ->assertJsonPath('resumen.total_cargos', $propio['monto'])
                ->assertJsonPath('resumen.total_ingresos', $propio['pago'])
                ->assertJsonPath('resumen.total_adeudos', $propio['monto'] - $propio['pago']);
        }
    }

    public function test_fraccionamiento_sin_datos_no_recibe_registros_ajenos(): void
    {
        $fraccionamiento = Fraccionamiento::create(['nombre' => 'Sin datos', 'activo' => true]);
        $usuario = new Usuario(['id_fraccionamiento' => $fraccionamiento->id, 'id_rol' => 1, 'activo' => true]);
        $usuario->id = 999;
        Sanctum::actingAs($usuario);

        foreach (['avisos', 'bitacoras', 'reportes/lote/'.$this->fraccionamientos[0]['lote']->id,
            'seguimiento-reporte?id_reporte='.$this->fraccionamientos[0]['reporte']->id] as $ruta) {
            $this->getJson('/api/'.$ruta)->assertOk()->assertExactJson([]);
        }
    }

    public function test_consultas_siguen_requiriendo_autenticacion(): void
    {
        foreach (['avisos', 'bitacoras', 'dashboard/2026', 'reportes/lote/1',
            'seguimiento-reporte?id_reporte=1', 'seguimiento-reporte/1'] as $ruta) {
            $this->getJson('/api/'.$ruta)->assertUnauthorized();
        }
    }
}
