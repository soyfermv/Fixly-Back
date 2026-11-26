<?php

namespace Tests\Feature;

use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DashboardCompatibilidadTest extends TestCase
{
    use RefreshDatabase;

    private function contexto(string $nombre = 'Prueba'): array
    {
        $fraccionamiento = DB::table('fraccionamientos')->insertGetId(['nombre' => $nombre, 'activo' => true]);
        DB::table('roles')->insertOrIgnore(['id' => 1, 'nombre' => 'Administrador', 'descripcion' => 'Prueba']);
        $usuario = Usuario::create(['nombre' => $nombre, 'email' => $fraccionamiento.'@example.test',
            'password' => 'ClavePrueba123!', 'id_rol' => 1, 'id_fraccionamiento' => $fraccionamiento, 'activo' => true]);
        $estatus = DB::table('status_lote')->insertGetId(['nombre' => 'Activo']);
        $lote = DB::table('lotes')->insertGetId(['numero' => $nombre, 'id_statuslote' => $estatus, 'id_fraccionamiento' => $fraccionamiento]);
        Sanctum::actingAs($usuario);

        return ['id_usuario' => $usuario->id, 'id_fraccionamiento' => $fraccionamiento, 'id_lote' => $lote];
    }

    private function cargo(array $contexto, array $cambios = []): int
    {
        return DB::table('cargos')->insertGetId(array_replace($contexto + [
            'monto' => 100, 'monto_recargo' => 0, 'fecha_emision' => '2026-01-01',
            'fecha_vencimiento' => '2026-01-10', 'estatus' => 'pendiente', 'activo' => true,
        ], $cambios));
    }

    private function pago(array $contexto, int $cargo, array $cambios = []): void
    {
        unset($contexto['id_lote']);
        DB::table('pagos')->insert(array_replace($contexto + ['id_cargo' => $cargo, 'monto' => 100,
            'fecha_pago' => '2026-01-15', 'estatus' => 'pagado', 'activo' => true], $cambios));
    }

    public function test_pagos_de_otro_mes_no_ocultan_adeudos_y_conserva_centavos(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-26 12:00:00'));
        $c = $this->contexto();
        $enero = $this->cargo($c, ['monto' => 100.95, 'estatus' => 'pagado']);
        $this->pago($c, $enero, ['monto' => 100.95, 'fecha_pago' => '2026-02-15']);
        $this->cargo($c, ['monto' => 200.37, 'monto_recargo' => 20.12, 'fecha_emision' => '2026-02-01']);

        foreach (['anio=2026&mes=2', 'anio=2026&mes=todos', 'anio=todos&mes=todos'] as $filtro) {
            $this->getJson('/api/dashboard?'.$filtro)->assertOk()
                ->assertJsonPath('resumen.total_ingresos', 100.95)
                ->assertJsonPath('resumen.total_adeudos', 220.49);
        }
        $this->getJson('/api/dashboard?anio=2026&mes=2')->assertOk()
            ->assertJsonPath('resumen.total_cargos', 220.49)
            ->assertJsonPath('finanzas.0.ingresos', 100.95)->assertJsonPath('finanzas.0.adeudos', 220.49);
        $this->getJson('/api/dashboard?anio=2026&mes=1')->assertOk()->assertJsonPath('finanzas.0.adeudos', 0);
        $this->getJson('/api/dashboard/metricas-avanzadas?anio=2026&mes=2')->assertOk()
            ->assertJsonPath('antiguedadAdeudos.3.monto', 220.49);
    }

    public function test_saldo_por_cargo_descuenta_solo_abonos_confirmados_activos(): void
    {
        $c = $this->contexto();
        $cargo = $this->cargo($c, ['monto' => 100.95]);
        $this->pago($c, $cargo, ['monto' => 25.10, 'fecha_pago' => '2026-02-15']);
        $this->pago($c, $cargo, ['monto' => 50, 'activo' => false]);
        $sinConfirmar = $this->cargo($c);
        $this->pago($c, $sinConfirmar, ['monto' => 100, 'estatus' => 'pendiente']);
        $excedido = $this->cargo($c);
        $this->pago($c, $excedido, ['monto' => 150]);
        $this->cargo($c, ['monto' => 999, 'estatus' => 'cancelado']);
        $this->cargo($c, ['monto' => 888, 'activo' => false]);

        $this->getJson('/api/dashboard?anio=2026&mes=1')->assertOk()
            ->assertJsonPath('resumen.total_adeudos', 175.85)
            ->assertJsonPath('finanzas.0.adeudos', 175.85);
    }

    public function test_saldo_no_descuenta_pagos_de_otro_fraccionamiento(): void
    {
        $propio = $this->contexto('Propio');
        $cargo = $this->cargo($propio);
        $ajeno = $this->contexto('Ajeno');
        $this->pago($ajeno, $cargo);
        Sanctum::actingAs(Usuario::findOrFail($propio['id_usuario']));
        $this->getJson('/api/dashboard?anio=2026&mes=1')->assertOk()
            ->assertJsonPath('resumen.total_adeudos', 100)->assertJsonPath('resumen.total_ingresos', 0);
    }

    public function test_ranking_respeta_el_mes_e_historico(): void
    {
        $c = $this->contexto();
        $this->pago($c, $this->cargo($c), ['monto' => 10.95]);
        $this->pago($c, $this->cargo($c), ['monto' => 20.37, 'fecha_pago' => '2026-02-15']);
        $this->getJson('/api/dashboard/rankings?anio=2026&mes=1')->assertOk()
            ->assertJsonPath('mesesMasIngresos', [['mes' => 'Ene', 'total' => 10.95]]);
        $this->getJson('/api/dashboard/rankings?anio=2026&mes=2')->assertOk()
            ->assertJsonPath('mesesMasIngresos', [['mes' => 'Feb', 'total' => 20.37]]);
        $this->getJson('/api/dashboard/rankings?anio=todos&mes=todos')->assertOk()->assertJsonCount(2, 'mesesMasIngresos');
    }

    public function test_resolucion_usa_primer_seguimiento_valido_y_omite_fechas_no_verificables(): void
    {
        $c = $this->contexto();
        $ajeno = $this->contexto('Ajeno');
        Sanctum::actingAs(Usuario::findOrFail($c['id_usuario']));
        $tipo = DB::table('tipo_reporte')->insertGetId(['nombre' => 'Prueba', 'comision' => 0, 'dias_vencimiento' => 1]);
        $datos = ['id_usuario' => $c['id_usuario'], 'id_fraccionamiento' => $c['id_fraccionamiento']];
        $reporte = DB::table('reportes')->insertGetId($datos + ['id_tipo_reporte' => $tipo, 'titulo' => 'Prueba', 'descripcion' => 'Prueba',
            'fecha_reporte' => '2026-01-10', 'estatus' => 'resuelto', 'created_at' => '2026-01-10 12:00:00', 'updated_at' => '2026-01-13 12:00:00']);
        foreach ([['resuelto', '2026-01-11 12:00:00'], ['cerrado', '2026-01-12 12:00:00'], ['resuelto', '2026-01-09 12:00:00']] as [$estado, $fecha]) {
            DB::table('seguimiento_reporte')->insert($datos + ['id_reporte' => $reporte, 'estatus' => $estado, 'fecha_actualizacion' => $fecha]);
        }
        DB::table('seguimiento_reporte')->insert(['id_usuario' => $ajeno['id_usuario'], 'id_fraccionamiento' => $ajeno['id_fraccionamiento'],
            'id_reporte' => $reporte, 'estatus' => 'resuelto', 'fecha_actualizacion' => '2026-01-10 13:00:00']);
        // Un reporte histórico sin seguimiento no debe usar updated_at como sustituto.
        DB::table('reportes')->insert($datos + ['id_tipo_reporte' => $tipo, 'titulo' => 'Sin fecha', 'descripcion' => 'Sin fecha',
            'fecha_reporte' => '2026-01-10', 'estatus' => 'cerrado', 'created_at' => '2026-01-10 12:00:00', 'updated_at' => '2026-01-20 12:00:00']);
        foreach (['anio=2026&mes=1', 'anio=todos&mes=todos'] as $filtro) {
            $this->getJson('/api/dashboard/metricas-avanzadas?'.$filtro)->assertOk()
                ->assertJsonPath('tiempoResolucion.0.horas', 24)->assertJsonCount(1, 'tiempoResolucion');
        }
        DB::table('reportes')->where('id', $reporte)->update(['updated_at' => '2026-02-20 12:00:00']);
        $this->getJson('/api/dashboard/metricas-avanzadas?anio=2026&mes=1')->assertOk()->assertJsonPath('tiempoResolucion.0.horas', 24);
    }

    public function test_los_tres_endpoints_admiten_anio_mes_e_historico(): void
    {
        $usuario = new Usuario(['id_fraccionamiento' => 1, 'id_rol' => 1, 'activo' => true]);
        $usuario->id = 1;
        Sanctum::actingAs($usuario);

        foreach (['anio=2026&mes=todos', 'anio=2026&mes=1', 'anio=todos&mes=todos'] as $filtro) {
            $this->getJson('/api/dashboard?'.$filtro)->assertOk()
                ->assertJsonStructure(['finanzas', 'reportes', 'estadoReportes', 'resumen']);
            $this->getJson('/api/dashboard/rankings?'.$filtro)->assertOk()
                ->assertJsonStructure(['topConceptos', 'topReportes', 'mesesMasIngresos']);
            $this->getJson('/api/dashboard/metricas-avanzadas?'.$filtro)->assertOk()
                ->assertJsonStructure(['tiempoResolucion', 'composicionIngresos', 'antiguedadAdeudos']);
        }
    }

    public function test_desglose_de_pago_separa_base_y_recargo_sin_funciones_exclusivas_del_motor(): void
    {
        $fraccionamiento = DB::table('fraccionamientos')->insertGetId(['nombre' => 'Prueba', 'activo' => true]);
        $rol = DB::table('roles')->insertGetId(['nombre' => 'Administrador', 'descripcion' => 'Prueba']);
        $usuario = Usuario::create(['nombre' => 'Prueba', 'email' => 'dashboard@example.test',
            'password' => 'ClavePrueba123!', 'id_rol' => $rol, 'id_fraccionamiento' => $fraccionamiento, 'activo' => true]);
        $estatus = DB::table('status_lote')->insertGetId(['nombre' => 'Activo']);
        $lote = DB::table('lotes')->insertGetId(['numero' => '1', 'id_statuslote' => $estatus, 'id_fraccionamiento' => $fraccionamiento]);
        $datos = ['id_usuario' => $usuario->id, 'id_fraccionamiento' => $fraccionamiento];
        $cargo = DB::table('cargos')->insertGetId($datos + ['id_lote' => $lote, 'monto' => 100, 'monto_recargo' => 20,
            'fecha_emision' => '2026-01-01', 'fecha_vencimiento' => '2026-01-10', 'estatus' => 'pagado', 'activo' => true]);
        DB::table('pagos')->insert($datos + ['id_cargo' => $cargo, 'monto' => 120, 'fecha_pago' => '2026-01-15', 'estatus' => 'pagado', 'activo' => true]);
        Sanctum::actingAs($usuario);

        $this->getJson('/api/dashboard/metricas-avanzadas?anio=2026&mes=1')->assertOk()
            ->assertJsonPath('composicionIngresos.0.normal', 100)
            ->assertJsonPath('composicionIngresos.0.recargos', 20);
    }
}
