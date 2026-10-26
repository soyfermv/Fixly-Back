<?php

namespace Tests\Feature;

use App\Models\{Cargo, ConceptoPago, EstatusLote, Fraccionamiento, Lote, LoteUsuario, Pago, Reporte, Rol, TipoReporte, TipoResidente, Usuario};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Http, Notification};
use Laravel\Sanctum\Sanctum;

class BillingIsolationRegressionTest extends \Tests\TestCase
{
    use RefreshDatabase;
    private Usuario $admin;
    private Usuario $a;
    private Usuario $b;
    private Lote $lote;
    private ConceptoPago $concepto;
    private TipoReporte $tipo;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake(); Http::preventStrayRequests();
        foreach (['Administrador', 'Residente'] as $rol) Rol::create(['nombre' => $rol, 'descripcion' => 'Auditoria']);
        $fracc = Fraccionamiento::create(['nombre' => 'Prueba', 'activo' => true]);
        foreach (['admin' => 1, 'a' => 2, 'b' => 2] as $nombre => $rol) {
            $this->$nombre = Usuario::create(['nombre' => $nombre, 'email' => $nombre.'@audit.test', 'password' => 'password', 'activo' => true, 'id_rol' => $rol, 'id_fraccionamiento' => $fracc->id]);
        }
        $status = EstatusLote::create(['nombre' => 'Activo']);
        $propietario = TipoResidente::create(['nombre' => 'Propietario', 'activo' => true]);
        $this->lote = Lote::create(['numero' => '1', 'id_fraccionamiento' => $fracc->id, 'id_statuslote' => $status->id, 'activo' => true]);
        LoteUsuario::create(['id_lote' => $this->lote->id, 'id_usuario' => $this->a->id, 'id_tipo_residente' => $propietario->id, 'activo' => true]);
        $this->concepto = ConceptoPago::create(['nombre' => 'Cuota', 'descripcion' => 'Prueba', 'monto_base' => 100, 'periodicidad' => 'mensual', 'dia_cobro' => 1, 'dias_gracia' => 0, 'recargo' => 10, 'activo' => true, 'id_fraccionamiento' => $fracc->id]);
        $this->tipo = TipoReporte::create(['nombre' => 'Prueba', 'comision' => 50, 'recargo' => 0, 'dias_vencimiento' => 15, 'activo' => true]);
        Sanctum::actingAs($this->admin);
    }

    private function cargo(string $estado = 'pendiente'): Cargo
    {
        return Cargo::create(['id_usuario' => $this->a->id, 'id_lote' => $this->lote->id, 'id_fraccionamiento' => $this->admin->id_fraccionamiento,
            'id_concepto_pago' => $this->concepto->id, 'origen' => 'periodico', 'monto' => 100, 'pago_total' => 100, 'monto_recargo' => 0,
            'estatus' => $estado, 'fecha_emision' => now()->subDays(3), 'fecha_vencimiento' => now()->subDay(), 'activo' => true]);
    }

    public function test_manual_charge_rejects_unassigned_resident(): void
    {
        $this->postJson('/api/cargos', ['id_concepto_pago' => $this->concepto->id, 'id_usuario' => $this->b->id,
            'id_lote' => $this->lote->id, 'monto' => 100])->assertUnprocessable()->assertJsonValidationErrors('id_usuario');
        $this->assertDatabaseCount('cargos', 0);
        $id = $this->postJson('/api/cargos', ['id_concepto_pago' => $this->concepto->id, 'id_usuario' => $this->a->id,
            'id_lote' => $this->lote->id, 'monto' => 100])->assertCreated()->json('cargo.id');
        $this->putJson('/api/cargos/'.$id, ['id_usuario' => $this->b->id])->assertUnprocessable();
        Sanctum::actingAs($this->b);
        $this->getJson('/api/conceptos-pago')->assertForbidden();
        $this->getJson('/api/conceptos-pago/'.$this->concepto->id)->assertForbidden();
        $this->getJson('/api/cargos/'.$id)->assertNotFound();
        Sanctum::actingAs($this->a);
        $this->getJson('/api/cargos/'.$id)->assertOk();
    }

    public function test_report_rejects_foreign_tenant_lot(): void
    {
        $otro = Fraccionamiento::create(['nombre' => 'Ajeno', 'activo' => true]);
        $lote = $this->lote->replicate(); $lote->id_fraccionamiento = $otro->id; $lote->save();
        $r = Reporte::create(['id_usuario' => $this->a->id, 'id_lote' => $this->lote->id, 'id_fraccionamiento' => $this->admin->id_fraccionamiento,
            'categoria' => 'fraccionamiento', 'titulo' => 'Falla', 'descripcion' => 'Prueba', 'fecha_reporte' => now(), 'estatus' => 'abierto', 'id_tipo_reporte' => $this->tipo->id]);
        $this->putJson('/api/reportes/'.$r->id, ['id_lote' => $lote->id])->assertUnprocessable()->assertJsonValidationErrors('id_lote');
        $this->assertSame($this->lote->id, $r->fresh()->id_lote);
    }

    public function test_deleting_resident_preserves_paid_history(): void
    {
        $cargo = $this->cargo('pagado');
        $pago = Pago::create(['id_cargo' => $cargo->id, 'id_usuario' => $this->a->id, 'id_fraccionamiento' => $this->admin->id_fraccionamiento,
            'monto' => 100, 'metodo_pago' => 'stripe', 'referencia' => 'pi_audit', 'fecha_pago' => now(), 'estatus' => 'pagado', 'activo' => true]);
        $this->deleteJson('/api/residentes/'.$this->a->id)->assertConflict();
        $this->assertSame(0, \App\Models\Bitacora::count());
        $this->assertDatabaseHas('cargos', ['id' => $cargo->id]);
        $this->assertDatabaseHas('pagos', ['id' => $pago->id]);
    }

    public function test_daily_surcharge_is_idempotent(): void
    {
        $cargo = $this->cargo('vencido');
        (new \App\Jobs\AplicarRecargosDiarios)->handle();
        $this->assertSame('10.00', $cargo->fresh()->monto_recargo);
        (new \App\Jobs\AplicarRecargosDiarios)->handle();
        $this->assertSame('10.00', $cargo->fresh()->monto_recargo);
        $this->assertEquals(110, $cargo->fresh()->total_a_pagar);
    }

    public function test_month_without_day31_generates_on_last_day(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-11-30 12:00:00'));
        $this->concepto->update(['dia_cobro' => 31]);
        $this->lote->conceptos()->attach($this->concepto->id, ['activo' => true]);
        (new \App\Jobs\GenerarCargosRecurrentes)->handle(app(\App\Services\CargoService::class));
        $this->assertDatabaseCount('cargos', 1);
        $this->assertSame('2026-11-30', Cargo::firstOrFail()->fecha_vencimiento->toDateString());
    }

    public function test_deleting_unassigned_lot_preserves_paid_history(): void
    {
        $cargo = $this->cargo('pagado');
        $pago = Pago::create(['id_cargo' => $cargo->id, 'id_usuario' => $this->a->id, 'id_fraccionamiento' => $this->admin->id_fraccionamiento,
            'monto' => 100, 'metodo_pago' => 'stripe', 'referencia' => 'pi_audit_lote', 'fecha_pago' => now(), 'estatus' => 'pagado', 'activo' => true]);
        $asignacion = LoteUsuario::where('id_lote', $this->lote->id)->firstOrFail();
        $this->deleteJson('/api/lotes-usuarios/'.$asignacion->id)->assertOk();
        $this->deleteJson('/api/lotes/'.$this->lote->id)->assertConflict();
        $this->assertDatabaseHas('cargos', ['id' => $cargo->id]);
        $this->assertDatabaseHas('pagos', ['id' => $pago->id]);
    }

    public function test_admin_payment_notice_names_actual_payer_on_shared_lot(): void
    {
        $inquilino = TipoResidente::create(['nombre' => 'Inquilino', 'activo' => true]);
        LoteUsuario::create(['id_lote' => $this->lote->id, 'id_usuario' => $this->b->id, 'id_tipo_residente' => $inquilino->id, 'activo' => true]);
        $cargo = $this->cargo(); $cargo->update(['id_usuario' => $this->b->id]);
        $this->postJson('/api/pagos', ['id_cargo' => $cargo->id, 'monto' => 100, 'metodo_pago' => 'efectivo'])
            ->assertCreated()->assertJsonPath('pago.id_usuario', $this->b->id);
        $aviso = \App\Models\Notificacion::where('id_usuario', $this->admin->id)->latest('id')->firstOrFail();
        $this->assertStringContainsString('perteneciente a b', $aviso->descripcion);
    }

    public function test_tenant_admin_cannot_change_shared_base_catalog(): void
    {
        $otro = Fraccionamiento::create(['nombre' => 'Otro', 'activo' => true]);
        $adminAjeno = Usuario::create(['nombre' => 'Ajeno', 'email' => 'ajeno@audit.test', 'password' => 'password', 'activo' => true, 'id_rol' => 1, 'id_fraccionamiento' => $otro->id]);
        Sanctum::actingAs($adminAjeno);
        $this->putJson('/api/tipo-reporte/'.$this->tipo->id, ['comision' => 999])->assertForbidden();
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/tipo-reporte/'.$this->tipo->id)->assertOk()->assertJsonPath('comision', fn ($valor) => (float) $valor === 50.0);
    }

    public function test_custom_catalog_and_assignments_are_isolated_by_tenant(): void
    {
        $id = $this->postJson('/api/tipo-reporte', ['nombre' => 'Local', 'comision' => 70, 'recargo' => 0,
            'dias_vencimiento' => 15, 'id_fraccionamiento' => 999])->assertCreated()->json('tipo.id');
        $this->assertDatabaseHas('tipo_reporte', ['id' => $id, 'id_fraccionamiento' => $this->admin->id_fraccionamiento]);
        $otro = Fraccionamiento::create(['nombre' => 'Otro', 'activo' => true]);
        $ajeno = Usuario::create(['nombre' => 'Ajeno', 'email' => 'otro@audit.test', 'password' => 'password', 'activo' => true, 'id_rol' => 1, 'id_fraccionamiento' => $otro->id]);
        Sanctum::actingAs($ajeno);
        $this->getJson('/api/tipo-reporte/'.$id)->assertNotFound();
        $this->putJson('/api/tipo-reporte/'.$id, ['comision' => 999])->assertNotFound();
        $this->deleteJson('/api/tipo-reporte/'.$id)->assertNotFound();
        $this->getJson('/api/tipo-reporte')->assertOk()->assertJsonMissing(['id' => $id]);
        Sanctum::actingAs($this->admin);
        $this->postJson('/api/lotes-usuarios', ['id_lote' => $this->lote->id, 'id_usuario' => $ajeno->id, 'id_tipo_residente' => 1])->assertUnprocessable();
        $this->assertTrue(LoteUsuario::where('id_usuario', $this->a->id)->firstOrFail()->activo);
    }

    public function test_surcharges_recover_missed_days_without_changing_paid_or_canceled_charges(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-10-24 12:00:00'));
        $cargo = $this->cargo('vencido');
        $cargo->update(['monto_recargo' => 10]);
        $pagado = $this->cargo('pagado');
        $cancelado = $this->cargo('cancelado');
        (new \App\Jobs\AplicarRecargosDiarios)->handle();
        $this->assertSame('10.00', $cargo->fresh()->monto_recargo);
        $this->travel(3)->days();
        (new \App\Jobs\AplicarRecargosDiarios)->handle();
        (new \App\Jobs\AplicarRecargosDiarios)->handle();
        $this->assertSame('40.00', $cargo->fresh()->monto_recargo);
        $this->assertSame('0.00', $pagado->fresh()->monto_recargo);
        $this->assertSame('0.00', $cancelado->fresh()->monto_recargo);
    }

    public function test_scheduler_recovers_last_day_across_months_without_duplicates(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-10-01 12:00:00'));
        $this->concepto->update(['dia_cobro' => 31]);
        $this->lote->conceptos()->attach($this->concepto->id, ['activo' => true]);
        \Illuminate\Support\Facades\DB::table('billing_checkpoints')->update(['procesado_hasta' => '2026-10-30']);
        $this->travelTo(\Carbon\Carbon::parse('2026-11-02 12:00:00'));
        $job = new \App\Jobs\GenerarCargosRecurrentes();
        $job->handle(app(\App\Services\CargoService::class));
        $job->handle(app(\App\Services\CargoService::class));
        $this->assertDatabaseCount('cargos', 1);
        $this->assertSame('2026-10-31', Cargo::firstOrFail()->fecha_vencimiento->toDateString());
        $this->travelTo(\Carbon\Carbon::parse('2026-11-30 12:00:00'));
        $job->handle(app(\App\Services\CargoService::class));
        $this->assertDatabaseCount('cargos', 2);
        $this->assertSame('2026-11-30', Cargo::latest('id')->firstOrFail()->fecha_vencimiento->toDateString());
    }

    public function test_lot_balances_and_private_reports_are_account_scoped(): void
    {
        $cargo = $this->cargo('vencido'); $cargo->update(['monto_recargo' => 10]);
        $inquilino = TipoResidente::create(['nombre' => 'Inquilino', 'activo' => true]);
        LoteUsuario::create(['id_lote' => $this->lote->id, 'id_usuario' => $this->b->id, 'id_tipo_residente' => $inquilino->id, 'activo' => true]);
        $otroCargo = $this->cargo(); $otroCargo->update(['id_usuario' => $this->b->id, 'monto' => 50]);
        Reporte::create(['id_usuario' => $this->a->id, 'id_lote' => $this->lote->id, 'id_fraccionamiento' => $this->admin->id_fraccionamiento,
            'categoria' => 'domicilio', 'titulo' => 'Privado', 'descripcion' => 'Prueba', 'fecha_reporte' => now(), 'estatus' => 'abierto']);
        Sanctum::actingAs($this->b);
        $this->getJson('/api/lotes')->assertOk()->assertJsonPath('0.saldo_pendiente', 50)->assertJsonPath('0.reportes_activos', 0);
        $this->getJson('/api/lotes/'.$this->lote->id)->assertOk()->assertJsonPath('saldo_pendiente', 50)->assertJsonCount(0, 'reportes_lista')->assertJsonCount(1, 'cargos_pendientes');
        LoteUsuario::where('id_usuario', $this->b->id)->update(['activo' => false]);
        $this->getJson('/api/lotes/'.$this->lote->id)->assertNotFound();
        $this->getJson('/api/lotes')->assertExactJson([]);
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/lotes/'.$this->lote->id)->assertOk()->assertJsonPath('saldo_pendiente', 160);
    }

    public function test_deactivated_account_loses_tokens_and_cannot_log_in(): void
    {
        $this->a->createToken('audit');
        $this->putJson('/api/residentes/'.$this->a->id, ['activo' => false])->assertOk();
        $this->assertSame(0, $this->a->tokens()->count());
        $this->postJson('/api/auth/login', ['email' => $this->a->email, 'password' => 'password'])->assertForbidden();
    }

    public function test_database_itself_rejects_deleting_a_financial_account(): void
    {
        $this->cargo();
        $this->expectException(\Illuminate\Database\QueryException::class);
        \Illuminate\Support\Facades\DB::table('usuarios')->where('id', $this->a->id)->delete();
    }

    public function test_leap_february_and_single_charge_recovery_are_not_duplicated(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2028-02-01 12:00:00'));
        $this->concepto->update(['dia_cobro' => 31]);
        $this->lote->conceptos()->attach($this->concepto->id, ['activo' => true]);
        \Illuminate\Support\Facades\DB::table('billing_checkpoints')->update(['procesado_hasta' => '2028-02-27']);
        $this->travelTo(\Carbon\Carbon::parse('2028-03-02 12:00:00'));
        (new \App\Jobs\GenerarCargosRecurrentes)->handle(app(\App\Services\CargoService::class));
        $this->assertSame('2028-02-29', Cargo::firstOrFail()->fecha_vencimiento->toDateString());
        $unico = $this->concepto->replicate(); $unico->nombre = 'Único'; $unico->periodicidad = 'unico'; $unico->dia_cobro = 1; $unico->save();
        $this->lote->conceptos()->attach($unico->id, ['activo' => true, 'created_at' => '2028-02-01 00:00:00']);
        \Illuminate\Support\Facades\DB::table('billing_checkpoints')->update(['procesado_hasta' => '2028-01-31']);
        (new \App\Jobs\GenerarCargosRecurrentes)->handle(app(\App\Services\CargoService::class));
        $this->assertSame(1, Cargo::where('id_concepto_pago', $unico->id)->count());
    }

    public function test_own_catalog_can_be_used_without_leaking_to_other_tenants(): void
    {
        $tipo = $this->postJson('/api/tipo-reporte', ['nombre' => 'Servicio local', 'comision' => 70,
            'recargo' => 0, 'dias_vencimiento' => 15])->assertCreated()->json('tipo.id');
        $this->putJson('/api/tipo-reporte/'.$tipo, ['comision' => 80])->assertOk();
        Sanctum::actingAs($this->a);
        $this->postJson('/api/reportes', ['categoria' => 'domicilio', 'id_lote' => $this->lote->id,
            'id_tipo_reporte' => $tipo, 'titulo' => 'Reparación', 'descripcion' => 'Prueba', 'fecha_reporte' => now(),
            'acepta_comision' => true, 'comision_confirmada' => 80])->assertCreated()->assertJsonPath('reporte.comision_importe', '80.00');
    }

    public function test_stale_reads_and_expiration_job_cannot_reopen_a_confirmed_payment(): void
    {
        $cargo = $this->cargo();
        $lecturaAtrasada = $cargo->fresh();
        $this->postJson('/api/pagos', ['id_cargo' => $cargo->id, 'monto' => 100, 'metodo_pago' => 'efectivo'])->assertCreated();
        $lecturaAtrasada->sincronizarEstatusPorVencimiento();
        (new \App\Jobs\MarcarCargosVencidos)->handle();
        $this->assertSame('pagado', $cargo->fresh()->estatus);
        $hoy = $this->cargo(); $hoy->update(['fecha_vencimiento' => today()]);
        (new \App\Jobs\MarcarCargosVencidos)->handle();
        $this->assertSame('pendiente', $hoy->fresh()->estatus);
    }

    public function test_negative_tariffs_and_fractional_centavos_are_rejected(): void
    {
        foreach ([['monto_base' => -1], ['recargo' => -1], ['dias_gracia' => -1], ['monto_base' => '10.001']] as $cambio) {
            $this->putJson('/api/conceptos-pago/'.$this->concepto->id, $cambio)->assertUnprocessable();
        }
        $this->assertSame('100.00', $this->concepto->fresh()->monto_base);
        $this->assertSame('10.00', $this->concepto->fresh()->recargo);
    }

    public function test_activation_before_due_date_never_charges_days_that_were_not_overdue(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-10-24 12:00:00'));
        $cargo = $this->cargo();
        $cargo->update(['fecha_vencimiento' => '2026-11-01', 'monto_recargo' => 10, 'recargo_aplicado_hasta' => '2026-10-24']);
        $this->travelTo(\Carbon\Carbon::parse('2026-11-02 12:00:00'));
        (new \App\Jobs\AplicarRecargosDiarios)->handle();
        $this->assertSame('10.00', $cargo->fresh()->monto_recargo);
        $this->travel(1)->day();
        (new \App\Jobs\AplicarRecargosDiarios)->handle();
        $this->assertSame('20.00', $cargo->fresh()->monto_recargo);
    }
}
