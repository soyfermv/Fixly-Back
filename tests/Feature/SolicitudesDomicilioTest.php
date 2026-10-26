<?php

namespace Tests\Feature;

use App\Models\{Cargo, EstatusLote, Fraccionamiento, Lote, LoteUsuario, Reporte, Rol, TipoReporte, TipoResidente, Usuario};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SolicitudesDomicilioTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $admin;
    private Usuario $residente;
    private Usuario $vecino;
    private Lote $lote;
    private TipoReporte $tipo;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        foreach (['Administrador', 'Residente'] as $rol) Rol::create(['nombre' => $rol, 'descripcion' => 'Prueba']);
        $fracc = Fraccionamiento::create(['nombre' => 'Prueba', 'activo' => true]);
        foreach (['admin' => 1, 'residente' => 2, 'vecino' => 2] as $nombre => $rol) {
            $this->$nombre = Usuario::create(['nombre' => $nombre, 'email' => $nombre.'@example.test', 'password' => 'password', 'activo' => true, 'id_rol' => $rol, 'id_fraccionamiento' => $fracc->id]);
        }
        $status = EstatusLote::create(['nombre' => 'Activo']);
        $this->tipo = TipoReporte::create(['nombre' => 'Plomería', 'comision' => 250, 'recargo' => 0, 'dias_vencimiento' => 15, 'activo' => true]);
        $tipo = TipoResidente::create(['nombre' => 'Propietario', 'activo' => true]);
        $this->lote = Lote::create(['numero' => '12', 'id_fraccionamiento' => $fracc->id, 'id_statuslote' => $status->id, 'activo' => true]);
        foreach ([$this->residente, $this->vecino] as $user) LoteUsuario::create(['id_lote' => $this->lote->id, 'id_usuario' => $user->id, 'id_tipo_residente' => $tipo->id, 'activo' => true]);
    }

    private function datos(): array
    {
        return ['categoria' => 'domicilio', 'id_lote' => $this->lote->id, 'titulo' => 'Fuga del lavabo',
            'ubicacion' => 'Baño principal', 'descripcion' => 'Sale agua debajo del lavabo',
            'id_tipo_reporte' => $this->tipo->id, 'acepta_comision' => true, 'comision_confirmada' => 250, 'fecha_reporte' => now()->toISOString()];
    }

    private function solicitud(): Reporte
    {
        Sanctum::actingAs($this->residente);
        $id = $this->postJson('/api/reportes', $this->datos())->assertCreated()->json('reporte.id');
        return Reporte::findOrFail($id);
    }

    public function test_exige_aceptar_la_comision_antes_de_enviar(): void
    {
        Sanctum::actingAs($this->residente);
        $datos = $this->datos(); unset($datos['acepta_comision']);
        $this->postJson('/api/reportes', $datos)->assertUnprocessable()->assertJsonValidationErrors('acepta_comision');
        $datos['acepta_comision'] = false;
        $this->postJson('/api/reportes', $datos)->assertUnprocessable();
        $this->assertDatabaseCount('reportes', 0);
    }

    public function test_resuelto_directo_genera_solo_la_comision_aceptada_una_vez_sin_foto(): void
    {
        $r = $this->solicitud();
        $this->assertSame('250.00', $r->comision_importe);
        $this->assertNotNull($r->comision_aceptada_at);
        $this->tipo->update(['comision' => 800]);
        Sanctum::actingAs($this->admin);
        $this->postJson('/api/seguimiento-reporte', ['id_reporte' => $r->id, 'comentario' => 'Reparación terminada', 'estatus' => 'resuelto'])->assertCreated();
        $this->putJson('/api/reportes/'.$r->id, ['estatus' => 'resuelto'])->assertOk();
        $this->assertDatabaseCount('cargos', 1);
        $cargo = Cargo::firstOrFail();
        $this->assertSame('250.00', $cargo->monto);
        $this->assertSame('0.00', $cargo->monto_recargo);
        $this->assertSame($this->residente->id, $cargo->id_usuario);
        $this->assertSame('Comisión por ayuda a domicilio', $cargo->conceptoPago->nombre);
    }

    public function test_cambio_de_tarifa_pide_confirmar_de_nuevo_y_no_crea_solicitud(): void
    {
        Sanctum::actingAs($this->residente);
        $this->tipo->update(['comision' => 700]);
        $this->postJson('/api/reportes', $this->datos())->assertConflict()->assertJsonPath('comision_actual', '700.00');
        $this->assertDatabaseCount('reportes', 0);
        $datos = $this->datos(); $datos['comision_confirmada'] = 700;
        $this->postJson('/api/reportes', $datos)->assertCreated()->assertJsonPath('reporte.comision_importe', '700.00');
    }

    public function test_falla_comunitaria_no_requiere_aceptacion_y_no_cobra(): void
    {
        Sanctum::actingAs($this->residente);
        $id = $this->postJson('/api/reportes', ['categoria' => 'fraccionamiento', 'id_tipo_reporte' => $this->tipo->id, 'descripcion' => 'Falla en el parque', 'fecha_reporte' => now()->toISOString()])->assertCreated()->json('reporte.id');
        $this->assertSame($this->lote->id, Reporte::findOrFail($id)->id_lote);
        Reporte::findOrFail($id)->update(['imagen' => 'original.jpg']);
        Sanctum::actingAs($this->admin);
        $this->putJson('/api/reportes/'.$id, ['estatus' => 'resuelto'])->assertOk();
        $this->assertDatabaseCount('cargos', 0);
    }

    public function test_listado_recupera_lote_del_reportante_sin_modificar_reportes_previos(): void
    {
        $r = Reporte::create(['categoria' => 'fraccionamiento', 'id_usuario' => $this->residente->id,
            'id_fraccionamiento' => $this->residente->id_fraccionamiento, 'titulo' => 'Parque',
            'descripcion' => 'Falla', 'fecha_reporte' => now(), 'estatus' => 'abierto']);
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/reportes')->assertOk()->assertJsonPath('0.lote_reportante.id', $this->lote->id);
        $this->assertNull($r->fresh()->id_lote);
        LoteUsuario::where('id_usuario', $this->residente->id)->update(['activo' => false]);
        $this->getJson('/api/reportes')->assertOk()->assertJsonPath('0.lote_reportante', null);
    }

    public function test_varios_lotes_requieren_elegir_cual_reporta(): void
    {
        $otro = $this->lote->replicate(); $otro->numero = '13'; $otro->save();
        $asignacion = LoteUsuario::where('id_usuario', $this->residente->id)->firstOrFail()->replicate();
        $asignacion->id_lote = $otro->id; $asignacion->save();
        Sanctum::actingAs($this->residente);
        $datos = ['categoria' => 'fraccionamiento', 'id_tipo_reporte' => $this->tipo->id,
            'descripcion' => 'Falla en el parque', 'fecha_reporte' => now()->toISOString()];
        $this->postJson('/api/reportes', $datos)->assertUnprocessable()->assertJsonValidationErrors('id_lote');
        $this->postJson('/api/reportes', $datos + ['id_lote' => $otro->id])->assertCreated()->assertJsonPath('reporte.id_lote', $otro->id);
    }

    public function test_solicitud_anterior_sin_aceptacion_puede_resolverse_sin_cobrar_nueva_comision(): void
    {
        $r = Reporte::create(['categoria' => 'domicilio', 'id_usuario' => $this->residente->id, 'id_fraccionamiento' => $this->residente->id_fraccionamiento, 'titulo' => 'Anterior', 'descripcion' => 'Prueba', 'id_lote' => $this->lote->id, 'id_tipo_reporte' => $this->tipo->id, 'fecha_reporte' => now(), 'estatus' => 'abierto']);
        Sanctum::actingAs($this->admin);
        $this->putJson('/api/reportes/'.$r->id, ['estatus' => 'resuelto'])->assertOk();
        $this->assertDatabaseCount('cargos', 0);
    }

    public function test_comision_cero_no_crea_adeudo_y_tambien_se_registra_aceptacion(): void
    {
        $this->tipo->update(['comision' => 0]);
        Sanctum::actingAs($this->residente);
        $datos = $this->datos(); $datos['comision_confirmada'] = 0;
        $id = $this->postJson('/api/reportes', $datos)->assertCreated()->json('reporte.id');
        $this->assertNotNull(Reporte::findOrFail($id)->comision_aceptada_at);
        Sanctum::actingAs($this->admin);
        $this->putJson('/api/reportes/'.$id, ['estatus' => 'resuelto'])->assertOk();
        $this->assertDatabaseCount('cargos', 0);
    }

    public function test_la_comision_no_puede_falsificarse_ni_modificarse_y_la_solicitud_es_privada(): void
    {
        Sanctum::actingAs($this->residente);
        $datos = $this->datos(); $datos['comision_importe'] = 1;
        $this->postJson('/api/reportes', $datos)->assertForbidden();
        $r = $this->solicitud();
        Sanctum::actingAs($this->vecino);
        $this->getJson('/api/reportes/'.$r->id)->assertNotFound();
        Sanctum::actingAs($this->admin);
        $this->putJson('/api/reportes/'.$r->id, ['comision_importe' => 10])->assertUnprocessable();
        $this->assertSame('250.00', $r->fresh()->comision_importe);
    }

    public function test_catalogo_completo_y_lote_asignado_se_siguen_validando(): void
    {
        $extra = TipoReporte::create(['nombre' => 'Reparación de portón', 'comision' => 700, 'recargo' => 0, 'dias_vencimiento' => 15, 'activo' => true]);
        Sanctum::actingAs($this->residente);
        $this->getJson('/api/tipo-reporte')->assertOk()->assertJsonFragment(['nombre' => $extra->nombre]);
        $datos = $this->datos(); $datos['id_tipo_reporte'] = $extra->id; $datos['comision_confirmada'] = 700;
        $this->postJson('/api/reportes', $datos)->assertCreated();
        $extra->update(['activo' => false]);
        $this->postJson('/api/reportes', $datos)->assertUnprocessable();
        LoteUsuario::where('id_usuario', $this->residente->id)->update(['activo' => false]);
        $this->postJson('/api/reportes', $this->datos())->assertUnprocessable();
    }

    public function test_comision_resuelta_se_paga_sin_modificacion_ni_perdida_de_historial(): void
    {
        $r = $this->solicitud();
        Sanctum::actingAs($this->admin);
        $seguimiento = $this->postJson('/api/seguimiento-reporte', ['id_reporte' => $r->id,
            'comentario' => 'Reparado', 'estatus' => 'resuelto'])->assertCreated()->json('id');
        $cargo = Cargo::where('id_reporte', $r->id)->firstOrFail();
        $this->getJson('/api/reportes')->assertOk()->assertJsonPath('0.tiene_cargo', true);
        foreach ([['monto' => 900], ['monto_recargo' => 50], ['id_usuario' => $this->vecino->id], ['activo' => false]] as $cambio) {
            $this->putJson('/api/cargos/'.$cargo->id, $cambio)->assertConflict();
        }
        $this->deleteJson('/api/cargos/'.$cargo->id)->assertConflict();
        $this->deleteJson('/api/reportes/'.$r->id)->assertConflict();
        $this->deleteJson('/api/seguimiento-reporte/'.$seguimiento)->assertConflict();
        $this->putJson('/api/seguimiento-reporte/'.$seguimiento, ['estatus' => 'abierto'])->assertConflict();
        $this->assertSame('resuelto', $r->fresh()->estatus);
        $this->assertSame('250.00', $cargo->fresh()->monto);
        $this->postJson('/api/pagos', ['id_cargo' => $cargo->id, 'monto' => 250, 'metodo_pago' => 'efectivo'])->assertCreated();
        $this->postJson('/api/pagos', ['id_cargo' => $cargo->id, 'monto' => 250, 'metodo_pago' => 'efectivo'])->assertUnprocessable();
        Sanctum::actingAs($this->residente);
        $pago = $this->getJson('/api/pagos')->assertOk()->json('0.id');
        $this->patchJson('/api/mi-actividad/pago/'.$pago, ['archivado' => true])->assertOk();
        $this->deleteJson('/api/reportes/'.$r->id.'/mi-lista')->assertOk();
        $hasta = \App\Models\Notificacion::where('id_usuario', $this->residente->id)->max('id');
        $this->deleteJson('/api/notificaciones', ['hasta_id' => $hasta])->assertOk();
        $this->assertDatabaseCount('pagos', 1);
        $this->assertDatabaseHas('reportes', ['id' => $r->id]);
        $this->assertDatabaseHas('cargos', ['id' => $cargo->id, 'estatus' => 'pagado']);
    }

    public function test_concepto_automatico_no_admite_asignaciones_ni_cargos_manuales(): void
    {
        $concepto = \App\Models\ConceptoPago::paraComisionDomicilio($this->admin->id_fraccionamiento);
        Sanctum::actingAs($this->admin);
        $this->postJson('/api/conceptos-pago/'.$concepto->id.'/asignar-lotes', ['lotes' => [$this->lote->id]])->assertConflict();
        $this->putJson('/api/conceptos-pago/'.$concepto->id, ['recargo' => 50])->assertConflict();
        $this->deleteJson('/api/conceptos-pago/'.$concepto->id)->assertConflict();
        $this->postJson('/api/cargos', ['id_concepto_pago' => $concepto->id, 'id_usuario' => $this->residente->id,
            'id_lote' => $this->lote->id, 'monto' => 0])->assertConflict();
        $this->assertNull(app(\App\Services\CargoService::class)->aplicarReglasYGenerarCargo($this->lote, $concepto));
        $this->assertDatabaseCount('cargos', 0);
    }

    public function test_tarea_de_recargos_no_incrementa_comision_aceptada(): void
    {
        $r = $this->solicitud();
        Sanctum::actingAs($this->admin);
        $this->putJson('/api/reportes/'.$r->id, ['estatus' => 'resuelto'])->assertOk();
        $cargo = Cargo::where('id_reporte', $r->id)->firstOrFail();
        $cargo->conceptoPago->update(['recargo' => 100]); // Simula configuración histórica anterior a la protección.
        $cargo->update(['estatus' => 'vencido', 'fecha_vencimiento' => now()->subDay()]);
        (new \App\Jobs\AplicarRecargosDiarios)->handle();
        (new \App\Jobs\AplicarRecargosDiarios)->handle();
        $this->assertSame('0.00', $cargo->fresh()->monto_recargo);
        $this->assertEquals(250, $cargo->fresh()->total_a_pagar);
    }

    public function test_editar_ultimo_seguimiento_sin_cargo_sincroniza_resolucion_y_no_duplica_comision(): void
    {
        $r = $this->solicitud();
        Sanctum::actingAs($this->admin);
        $id = $this->postJson('/api/seguimiento-reporte', ['id_reporte' => $r->id,
            'comentario' => 'Visita', 'estatus' => 'en_proceso'])->assertCreated()->json('id');
        $this->putJson('/api/seguimiento-reporte/'.$id, ['estatus' => 'resuelto'])->assertOk();
        $this->assertSame('resuelto', $r->fresh()->estatus);
        $this->assertDatabaseHas('cargos', ['id_reporte' => $r->id, 'monto' => 250]);
        $this->putJson('/api/seguimiento-reporte/'.$id, ['estatus' => 'resuelto', 'comentario' => 'Terminado'])->assertOk();
        $this->postJson('/api/seguimiento-reporte', ['id_reporte' => $r->id,
            'comentario' => 'Verificación', 'estatus' => 'resuelto'])->assertCreated();
        $this->assertDatabaseCount('cargos', 1);
    }

    public function test_listado_financiero_separa_diez_comisiones_y_pagina_sin_agrupar_importes(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->tipo->update(['comision' => 80 + $i]);
            Sanctum::actingAs($this->residente);
            $datos = $this->datos();
            $datos['titulo'] = 'Servicio contratado '.($i + 1);
            $datos['comision_confirmada'] = 80 + $i;
            $id = $this->postJson('/api/reportes', $datos)->assertCreated()->json('reporte.id');
            Sanctum::actingAs($this->admin);
            $this->putJson('/api/reportes/'.$id, ['estatus' => 'resuelto'])->assertOk();
        }
        $primera = $this->getJson('/api/conceptos-pago/listado?per_page=5')->assertOk()
            ->assertJsonPath('total', 10)->assertJsonCount(5, 'data')->json('data');
        $segunda = $this->getJson('/api/conceptos-pago/listado?per_page=5&page=2')->assertOk()
            ->assertJsonPath('total', 10)->assertJsonCount(5, 'data')->json('data');
        $filas = collect([...$primera, ...$segunda]);
        $this->assertCount(10, $filas->pluck('id')->unique());
        $this->assertCount(10, $filas->pluck('id_reporte')->unique());
        $this->assertEquals(range(80, 89), $filas->pluck('monto_base')->map(fn ($monto) => (float) $monto)->sort()->values()->all());
        $this->assertTrue($filas->every(fn ($fila) => $fila['tipo_fila'] === 'comision' && $fila['residente_nombre'] === 'residente' && $fila['lote_numero'] === '12'));
        $this->getJson('/api/conceptos-pago/listado?buscar=Servicio%20contratado%2010')->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/api/conceptos-pago/listado?periodicidad=mensual')->assertOk()->assertJsonPath('total', 0);
        $this->getJson('/api/conceptos-pago/listado?estado=inactivos')->assertOk()->assertJsonPath('total', 0);
        $this->assertDatabaseCount('cargos', 10);
        Sanctum::actingAs($this->residente);
        $this->getJson('/api/conceptos-pago/listado')->assertForbidden();
        $otro = Fraccionamiento::create(['nombre' => 'Otro', 'activo' => true]);
        $this->admin->update(['id_fraccionamiento' => $otro->id]);
        Sanctum::actingAs($this->admin->fresh());
        $this->getJson('/api/conceptos-pago/listado')->assertOk()->assertJsonPath('total', 0);
    }

    public function test_notificaciones_identifican_categoria_y_destino_por_rol(): void
    {
        foreach (['domicilio', 'fraccionamiento'] as $categoria) {
            Sanctum::actingAs($this->residente);
            $datos = $this->datos(); $datos['categoria'] = $categoria;
            if ($categoria === 'fraccionamiento') unset($datos['acepta_comision'], $datos['comision_confirmada']);
            $id = $this->postJson('/api/reportes', $datos)->assertCreated()->json('reporte.id');
            $notificacion = \App\Models\Notificacion::where('id_usuario', $this->residente->id)->where('id_reporte', $id)->firstOrFail();
            $this->assertSame($categoria, $notificacion->categoria_reporte);
            $this->assertStringContainsString($categoria === 'domicilio' ? 'Ayuda a domicilio' : 'Reporte del fraccionamiento', $notificacion->titulo);
            $this->getJson('/api/notificaciones')->assertOk()->assertJsonFragment([
                'idReporte' => $id, 'categoriaReporte' => $categoria,
                'url' => '/residente/reportes?categoria='.$categoria.'&reporte='.$id,
            ]);
            Sanctum::actingAs($this->admin);
            $this->getJson('/api/notificaciones')->assertOk()->assertJsonFragment([
                'idReporte' => $id, 'categoriaReporte' => $categoria,
                'url' => '/reportes?categoria='.$categoria.'&reporte='.$id,
            ]);
            $this->postJson('/api/seguimiento-reporte', ['id_reporte' => $id, 'comentario' => 'Atendido', 'estatus' => 'resuelto'])->assertCreated();
            $estado = \App\Models\Notificacion::where('id_usuario', $this->residente->id)->where('id_reporte', $id)
                ->where('estado_reporte', 'resuelto')->firstOrFail();
            $this->assertSame($categoria, $estado->categoria_reporte);
            $reporte = Reporte::findOrFail($id);
            $push = new \App\Notifications\EstadoReporteNotification($reporte, 'resuelto');
            $payload = $push->toWebPush($this->residente, $push)->toArray();
            $this->assertSame('/residente/reportes?categoria='.$categoria.'&reporte='.$id, $payload['data']['url']);
            $this->assertSame($categoria, $payload['data']['categoriaReporte']);
        }
        Sanctum::actingAs($this->vecino);
        $this->getJson('/api/notificaciones')->assertOk()->assertJsonCount(0);
    }
}

