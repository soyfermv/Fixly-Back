<?php

namespace Tests\Feature;

use App\Jobs\GenerarCargosRecurrentes;
use App\Models\{Cargo, ConceptoPago, EstatusLote, Fraccionamiento, Lote, LoteUsuario, Notificacion, Rol, TipoResidente, Usuario};
use App\Services\CargoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ConceptoAsignacionCargoTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $admin;
    private Usuario $residente;
    private Lote $lote;
    private ConceptoPago $concepto;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(\Carbon\Carbon::parse('2026-10-23 12:00:00', config('app.timezone')));
        Rol::unguarded(function () {
            Rol::create(['id' => 1, 'nombre' => 'Administrador', 'descripcion' => 'Prueba']);
            Rol::create(['id' => 2, 'nombre' => 'Residente', 'descripcion' => 'Prueba']);
        });
        $fracc = Fraccionamiento::create(['nombre' => 'Prueba', 'activo' => true]);
        $this->admin = Usuario::create(['nombre' => 'Admin', 'email' => 'admin@example.com', 'password' => 'password', 'activo' => true, 'id_rol' => 1, 'id_fraccionamiento' => $fracc->id]);
        $this->residente = Usuario::create(['nombre' => 'Residente', 'email' => 'residente@example.com', 'password' => 'password', 'activo' => true, 'id_rol' => 2, 'id_fraccionamiento' => $fracc->id]);
        $status = EstatusLote::create(['nombre' => 'Activo']);
        $tipo = TipoResidente::create(['nombre' => 'Propietario', 'activo' => true]);
        $this->lote = Lote::create(['numero' => '12', 'id_statuslote' => $status->id, 'id_fraccionamiento' => $fracc->id, 'activo' => true]);
        LoteUsuario::create(['id_lote' => $this->lote->id, 'id_usuario' => $this->residente->id, 'id_tipo_residente' => $tipo->id, 'activo' => true]);
        $this->concepto = ConceptoPago::create(['nombre' => 'Mantenimiento', 'descripcion' => 'Cuota mensual', 'id_fraccionamiento' => $fracc->id, 'monto_base' => 500, 'periodicidad' => 'mensual', 'dia_cobro' => 1, 'dias_gracia' => 0, 'activo' => true]);
        Sanctum::actingAs($this->admin);
    }

    private function asignar(bool $emitir = false)
    {
        return $this->postJson('/api/conceptos-pago/'.$this->concepto->id.'/asignar-lotes', ['lotes' => [$this->lote->id], 'generar_primer_cargo' => $emitir]);
    }

    public function test_listado_conserva_cuotas_y_no_muestra_concepto_automatico_vacio(): void
    {
        ConceptoPago::paraComisionDomicilio($this->admin->id_fraccionamiento);
        $this->getJson('/api/conceptos-pago/listado')->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('data.0.tipo_fila', 'concepto')
            ->assertJsonPath('data.0.id', $this->concepto->id)
            ->assertJsonPath('data.0.nombre', 'Mantenimiento')
            ->assertJsonPath('data.0.id_reporte', null);
        $this->getJson('/api/conceptos-pago/listado?periodicidad=mensual')->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/api/conceptos-pago/listado?estado=inactivos')->assertOk()->assertJsonPath('total', 0);
        $this->getJson('/api/conceptos-pago/listado?per_page=101')->assertUnprocessable();
        $this->assertDatabaseCount('cargos', 0);
    }

    public function test_listado_muestra_rango_real_de_comisiones_activas_sin_cambiar_monto_base(): void
    {
        $this->asignar(true)->assertOk();
        $cargo = Cargo::firstOrFail();
        $cargo->update(['origen' => 'reporte', 'monto' => 250, 'periodo_cobro' => null]);
        $otro = $cargo->replicate();
        $otro->monto = 700;
        $otro->save();
        $inactivo = $cargo->replicate();
        $inactivo->monto = 900;
        $inactivo->activo = false;
        $inactivo->save();
        $cuota = $cargo->replicate();
        $cuota->origen = 'periodico';
        $cuota->monto = 1500;
        $cuota->save();

        $this->getJson('/api/conceptos-pago')->assertOk()
            ->assertJsonPath('0.reportes_cobrados', 2)
            ->assertJsonPath('0.monto_base', '500.00')
            ->assertJson(fn ($json) => $json->has('0', fn ($item) => $item
                ->where('comision_minima', fn ($valor) => (float) $valor === 250.0)
                ->where('comision_maxima', fn ($valor) => (float) $valor === 700.0)
                ->etc()));
    }

    public function test_asignar_sin_confirmacion_no_emite_un_adeudo(): void
    {
        $this->asignar()->assertOk()->assertJsonPath('cargos_generados', 0);
        $this->assertDatabaseCount('cargos', 0);
        $this->assertDatabaseHas('lote_concepto', ['id_lote' => $this->lote->id, 'id_concepto_pago' => $this->concepto->id, 'activo' => true]);
    }

    public function test_primer_cargo_confirmado_se_muestra_solo_al_residente_propietario(): void
    {
        $this->asignar(true)->assertOk()->assertJsonPath('cargos_generados', 1);
        $cargo = Cargo::firstOrFail();
        $this->assertSame($this->residente->id, $cargo->id_usuario);
        $this->assertSame('2026-11-01', $cargo->fecha_vencimiento->toDateString());
        $this->assertSame('500.00', $cargo->pago_total);
        Sanctum::actingAs($this->residente);
        $this->getJson('/api/cargos')->assertOk()->assertJsonCount(1)->assertJsonPath('0.concepto_pago.nombre', 'Mantenimiento');
        $otro = Usuario::create(['nombre' => 'Otro', 'email' => 'otro@example.com', 'password' => 'password', 'activo' => true, 'id_rol' => 2, 'id_fraccionamiento' => $this->admin->id_fraccionamiento]);
        Sanctum::actingAs($otro);
        $this->getJson('/api/cargos')->assertOk()->assertJsonCount(0);
    }

    public function test_repetir_guardado_y_llegar_al_dia_de_cobro_no_duplica_el_primer_cargo(): void
    {
        $this->asignar(true)->assertOk()->assertJsonPath('cargos_generados', 1);
        $this->asignar(true)->assertOk()->assertJsonPath('cargos_generados', 0);
        $this->travelTo(\Carbon\Carbon::parse('2026-11-01 00:00:00', config('app.timezone')));
        (new GenerarCargosRecurrentes)->handle(app(CargoService::class));
        $this->assertDatabaseCount('cargos', 1);
        $this->assertSame(1, Notificacion::where('id_usuario', $this->residente->id)->count());
        $this->travelTo(\Carbon\Carbon::parse('2026-12-01 00:00:00', config('app.timezone')));
        (new GenerarCargosRecurrentes)->handle(app(CargoService::class));
        $this->assertDatabaseCount('cargos', 2);
    }

    public function test_propietario_inactivo_o_lote_inactivo_no_generan_cargos(): void
    {
        $this->residente->update(['activo' => false]);
        $this->asignar(true)->assertUnprocessable();
        $this->assertDatabaseCount('cargos', 0);
        $this->assertDatabaseCount('lote_concepto', 0);
        $this->residente->update(['activo' => true]);
        $this->lote->update(['activo' => false]);
        $this->asignar(true)->assertUnprocessable();
        $this->assertDatabaseCount('cargos', 0);
        $this->assertDatabaseCount('lote_concepto', 0);
    }
}
