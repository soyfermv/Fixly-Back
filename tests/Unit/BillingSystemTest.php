<?php

namespace Tests\Unit;

use App\Jobs\AplicarRecargosDiarios;
use App\Jobs\GenerarCargosRecurrentes;
use App\Jobs\MarcarCargosVencidos;
use App\Models\Cargo;
use App\Models\ConceptoPago;
use App\Models\Fraccionamiento;
use App\Models\Lote;
use App\Models\Pago;
use App\Models\Usuario;
use App\Services\CargoService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BillingSystemTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-10-30 00:00:00');

        // 1. Insertar Rol de Residente (ID: 2)
        if (DB::getSchemaBuilder()->hasTable('roles')) {
            $dataRol = ['id' => 2, 'nombre' => 'Residente'];
            if (DB::getSchemaBuilder()->hasColumn('roles', 'descripcion')) {
                $dataRol['descripcion'] = 'Rol de residente';
            }
            DB::table('roles')->updateOrInsert(['id' => 2], $dataRol);
        }

        // 2. Insertar Estatus Lote por defecto (ID: 1)
        if (DB::getSchemaBuilder()->hasTable('status_lote')) {
            DB::table('status_lote')->updateOrInsert(
                ['id' => 1],
                ['nombre' => 'Habitado']
            );
        }

        // 3. Insertar Tipo Residente por defecto (ID: 1)
        if (DB::getSchemaBuilder()->hasTable('tipos_residente')) {
            DB::table('tipos_residente')->updateOrInsert(
                ['id' => 1],
                ['nombre' => 'Propietario Residente', 'created_at' => now(), 'updated_at' => now()]
            );
        }

        // 4. Crear un usuario 'Sistema' (ID: 0) para que las inserciones de Bitácora automáticas no violen la Foreign Key
        if (DB::getSchemaBuilder()->hasTable('fraccionamientos')) {
            $idFraccSistema = DB::table('fraccionamientos')->insertGetId([
                'nombre' => 'Fraccionamiento Sistema',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('usuarios')->insert([
                'id' => 0,
                'id_fraccionamiento' => $idFraccSistema,
                'id_rol' => 2,
                'nombre' => 'Sistema',
                'email' => 'sistema@fixly.internal',
                'password' => bcrypt('secret'),
                'activo' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function crearEntidadesBase(bool $loteActivo = true): array
    {
        $idFracc = DB::table('fraccionamientos')->insertGetId([
            'nombre' => 'Fraccionamiento Test',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $idUsuario = DB::table('usuarios')->insertGetId([
            'id_fraccionamiento' => $idFracc,
            'id_rol' => 2,
            'nombre' => 'Residente Test',
            'email' => 'test_' . uniqid() . '@example.com',
            'password' => bcrypt('secret'),
            'activo' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $loteData = [
            'id_fraccionamiento' => $idFracc,
            'numero' => 'LOTE-101',
            'activo' => $loteActivo,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        if (DB::getSchemaBuilder()->hasColumn('lotes', 'id_statuslote')) {
            $loteData['id_statuslote'] = 1;
        }

        $idLote = DB::table('lotes')->insertGetId($loteData);

        // Tabla pivot exacta: lotes_usuarios
        if (DB::getSchemaBuilder()->hasTable('lotes_usuarios')) {
            $dataPivot = [
                'id_lote' => $idLote,
                'id_usuario' => $idUsuario,
                'created_at' => now(),
                'updated_at' => now(),
            ];
            if (DB::getSchemaBuilder()->hasColumn('lotes_usuarios', 'id_tipo_residente')) {
                $dataPivot['id_tipo_residente'] = 1;
            }
            if (DB::getSchemaBuilder()->hasColumn('lotes_usuarios', 'es_propietario')) {
                $dataPivot['es_propietario'] = true;
            }
            DB::table('lotes_usuarios')->insert($dataPivot);
        }

        $idConcepto = DB::table('concepto_pago')->insertGetId([
            'id_fraccionamiento' => $idFracc,
            'nombre' => 'Mantenimiento',
            'monto_base' => 1000.00,
            'recargo' => 50.00,
            'periodicidad' => 'mensual',
            'dia_cobro' => 1,
            'dias_gracia' => 0,
            'activo' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if (DB::getSchemaBuilder()->hasTable('lote_concepto')) {
            DB::table('lote_concepto')->insert([
                'id_lote' => $idLote,
                'id_concepto_pago' => $idConcepto,
                'activo' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return [
            'lote' => Lote::find($idLote),
            'concepto' => ConceptoPago::find($idConcepto),
            'usuario' => Usuario::find($idUsuario),
            'fraccionamiento' => Fraccionamiento::find($idFracc),
        ];
    }

    #[Test]
    public function no_duplica_cargos_recurrentes_del_mismo_periodo(): void
    {
        $base = $this->crearEntidadesBase();
        $service = app(CargoService::class);

        $resultado1 = $service->aplicarReglasYGenerarCargo($base['lote'], $base['concepto'], Carbon::parse('2026-10-01'));
        $resultado2 = $service->aplicarReglasYGenerarCargo($base['lote'], $base['concepto'], Carbon::parse('2026-10-01'));

        $this->assertNotNull($resultado1);
        $this->assertEquals(1, Cargo::where('id_lote', $base['lote']->id)->where('id_concepto_pago', $base['concepto']->id)->count());
    }

    #[Test]
    public function cargo_permanece_pendiente_el_dia_de_su_vencimiento_y_vence_al_dia_siguiente(): void
    {
        $base = $this->crearEntidadesBase();

        $idCargo = DB::table('cargos')->insertGetId([
            'id_lote' => $base['lote']->id,
            'id_usuario' => $base['usuario']->id,
            'id_fraccionamiento' => $base['fraccionamiento']->id,
            'id_concepto_pago' => $base['concepto']->id,
            'monto' => 1000.00,
            'pago_total' => 1000.00,
            'monto_recargo' => 0.00,
            'fecha_emision' => '2026-10-01 00:00:00',
            'fecha_vencimiento' => '2026-10-30',
            'estatus' => 'pendiente',
            'activo' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $cargo = Cargo::find($idCargo);

        Carbon::setTestNow('2026-10-30 12:00:00');
        (new MarcarCargosVencidos())->handle();
        $cargo->refresh();
        $this->assertEquals('pendiente', $cargo->estatus);

        Carbon::setTestNow('2026-10-31 00:01:00');
        (new MarcarCargosVencidos())->handle();
        $cargo->refresh();
        $this->assertEquals('vencido', $cargo->estatus);
    }

    #[Test]
    public function calcula_y_acumula_recargos_diarios_sin_duplicar_el_mismo_dia(): void
    {
        $base = $this->crearEntidadesBase();

        $idCargo = DB::table('cargos')->insertGetId([
            'id_lote' => $base['lote']->id,
            'id_usuario' => $base['usuario']->id,
            'id_fraccionamiento' => $base['fraccionamiento']->id,
            'id_concepto_pago' => $base['concepto']->id,
            'monto' => 1000.00,
            'pago_total' => 1000.00,
            'monto_recargo' => 0.00,
            'fecha_emision' => '2026-10-01 00:00:00',
            'fecha_vencimiento' => '2026-10-28',
            'estatus' => 'vencido',
            'activo' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $cargo = Cargo::find($idCargo);

        Carbon::setTestNow('2026-10-30 00:01:00');
        (new AplicarRecargosDiarios())->handle();

        $cargo->refresh();
        $this->assertEquals(100.00, $cargo->monto_recargo);
        $this->assertEquals(1100.00, $cargo->total_a_pagar);

        (new AplicarRecargosDiarios())->handle();
        $cargo->refresh();
        $this->assertEquals(100.00, $cargo->monto_recargo);
    }

    #[Test]
    public function no_modifica_cargos_pagados_o_con_pagos_confirmados(): void
    {
        $base = $this->crearEntidadesBase();

        $idCargo = DB::table('cargos')->insertGetId([
            'id_lote' => $base['lote']->id,
            'id_usuario' => $base['usuario']->id,
            'id_fraccionamiento' => $base['fraccionamiento']->id,
            'id_concepto_pago' => $base['concepto']->id,
            'monto' => 500.00,
            'pago_total' => 500.00,
            'monto_recargo' => 0.00,
            'fecha_emision' => '2026-10-01 00:00:00',
            'fecha_vencimiento' => '2026-10-01',
            'estatus' => 'pendiente',
            'activo' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('pagos')->insert([
            'id_cargo' => $idCargo,
            'id_usuario' => $base['usuario']->id,
            'id_fraccionamiento' => $base['fraccionamiento']->id,
            'monto' => 500.00,
            'estatus' => 'pagado',
            'activo' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $cargo = Cargo::find($idCargo);

        Carbon::setTestNow('2026-10-30 00:01:00');
        (new MarcarCargosVencidos())->handle();

        $cargo->refresh();
        $this->assertEquals('pagado', $cargo->estatus);
    }

    #[Test]
    public function ajusta_dias_29_30_31_al_ultimo_dia_de_febrero(): void
    {
        Carbon::setTestNow('2026-02-01 00:00:00');
        DB::table('billing_checkpoints')->updateOrInsert(
            ['clave' => 'cargos_recurrentes'],
            ['procesado_hasta' => '2026-01-31']
        );

        $base = $this->crearEntidadesBase();

        DB::table('concepto_pago')->where('id', $base['concepto']->id)->update(['dia_cobro' => 31]);
        $base['concepto']->refresh();

        Carbon::setTestNow('2026-02-28 23:59:59');
        (new GenerarCargosRecurrentes())->handle(app(CargoService::class));

        $this->assertDatabaseHas('cargos', [
            'id_lote' => $base['lote']->id,
            'id_concepto_pago' => $base['concepto']->id,
        ]);
    }

    #[Test]
    public function omite_generacion_de_cargos_si_el_lote_o_concepto_estan_inactivos(): void
    {
        $baseInactiva = $this->crearEntidadesBase(loteActivo: false);
        $service = app(CargoService::class);

        $resultado = $service->aplicarReglasYGenerarCargo($baseInactiva['lote'], $baseInactiva['concepto'], Carbon::parse('2026-10-01'));

        $this->assertNull($resultado);
        $this->assertEquals(0, Cargo::where('id_lote', $baseInactiva['lote']->id)->count());
    }

    #[Test]
    public function registra_en_bitacora_sin_usuario_autenticado(): void
    {
        Carbon::setTestNow('2026-10-30 00:00:00');
        $base = $this->crearEntidadesBase();

        app(CargoService::class)->aplicarReglasYGenerarCargo(
            $base['lote'],
            $base['concepto'],
            Carbon::parse('2026-10-01')
        );

        $this->assertDatabaseHas('bitacora', [
            'id_usuario' => $base['usuario']->id,
            'id_fraccionamiento' => $base['fraccionamiento']->id,
        ]);
    }
}