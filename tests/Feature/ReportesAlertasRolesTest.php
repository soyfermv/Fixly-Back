<?php

namespace Tests\Feature;

use App\Models\{AlertaPanico, EstatusLote, Fraccionamiento, Lote, LoteUsuario, Reporte, Rol, SeguimientoReporte, TipoReporte, TipoResidente, Usuario};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReportesAlertasRolesTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $admin;
    private Usuario $residente;
    private Usuario $vecino;
    private Usuario $vigilante;
    private Lote $lote;
    private Lote $otroLote;
    private Reporte $reporteLote;
    private Reporte $reporteGeneral;
    private Reporte $reporteVecino;
    private TipoReporte $tipo;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        foreach (['Administrador', 'Residente', 'Vigilante'] as $nombre) {
            Rol::create(['nombre' => $nombre, 'descripcion' => 'Prueba']);
        }
        $fracc = Fraccionamiento::create(['nombre' => 'Prueba', 'activo' => true]);
        foreach (['admin' => 1, 'residente' => 2, 'vecino' => 2, 'vigilante' => 3] as $nombre => $rol) {
            $this->$nombre = Usuario::create([
                'nombre' => $nombre, 'email' => $nombre.'@example.test', 'password' => 'Prueba123!',
                'id_fraccionamiento' => $fracc->id, 'id_rol' => $rol, 'activo' => true,
            ]);
        }
        $estatus = EstatusLote::create(['nombre' => 'Activo']);
        $tipoResidente = TipoResidente::create(['nombre' => 'Propietario', 'activo' => true]);
        foreach (['lote' => $this->residente, 'otroLote' => $this->vecino] as $nombre => $usuario) {
            $this->$nombre = Lote::create([
                'numero' => $nombre, 'id_fraccionamiento' => $fracc->id, 'id_statuslote' => $estatus->id,
            ]);
            LoteUsuario::create([
                'id_usuario' => $usuario->id, 'id_lote' => $this->$nombre->id,
                'id_tipo_residente' => $tipoResidente->id, 'activo' => true,
            ]);
        }
        $this->tipo = TipoReporte::create([
            'nombre' => 'Prueba', 'comision' => 100, 'recargo' => 10, 'dias_vencimiento' => 5, 'activo' => true,
        ]);
        foreach (['reporteLote' => [$this->admin, $this->lote],
            'reporteGeneral' => [$this->residente, null],
            'reporteVecino' => [$this->vecino, $this->otroLote]] as $nombre => [$autor, $lote]) {
            $this->$nombre = Reporte::create([
                'id_usuario' => $autor->id, 'id_fraccionamiento' => $fracc->id, 'id_lote' => $lote?->id,
                'id_tipo_reporte' => $this->tipo->id, 'titulo' => $nombre, 'descripcion' => 'Prueba',
                'fecha_reporte' => now(), 'estatus' => 'abierto',
            ]);
            SeguimientoReporte::create([
                'id_usuario' => $this->admin->id, 'id_fraccionamiento' => $fracc->id,
                'id_reporte' => $this->$nombre->id, 'comentario' => $nombre, 'estatus' => 'abierto',
            ]);
        }
    }

    private function datosReporte(): array
    {
        return ['titulo' => 'Nuevo', 'descripcion' => 'Prueba', 'id_lote' => $this->lote->id,
            'id_tipo_reporte' => $this->tipo->id, 'fecha_reporte' => now()->toDateString(),
            'estatus' => 'abierto', 'activo' => 1];
    }

    public function test_residente_borra_solo_de_su_lista_y_conserva_seguimiento_cargos_y_pagos(): void
    {
        $cargo = \App\Models\Cargo::create([
            'id_reporte' => $this->reporteGeneral->id, 'id_usuario' => $this->residente->id,
            'id_fraccionamiento' => $this->residente->id_fraccionamiento, 'id_lote' => null,
            'monto' => 100, 'fecha_vencimiento' => now()->addDays(5), 'estatus' => 'pagado', 'activo' => true,
        ]);
        $pago = \App\Models\Pago::create([
            'id_cargo' => $cargo->id, 'id_usuario' => $this->residente->id,
            'id_fraccionamiento' => $this->residente->id_fraccionamiento, 'monto' => 100,
            'fecha_pago' => now(), 'estatus' => 'pagado', 'activo' => true,
        ]);
        Sanctum::actingAs($this->vecino);
        $this->deleteJson('/api/reportes/'.$this->reporteGeneral->id.'/mi-lista')->assertNotFound();
        Sanctum::actingAs($this->residente);
        $this->deleteJson('/api/reportes/'.$this->reporteGeneral->id.'/mi-lista')->assertOk();
        $this->getJson('/api/reportes/'.$this->reporteGeneral->id)->assertNotFound();
        $this->getJson('/api/reportes')->assertOk()->assertJsonCount(1);
        $this->assertDatabaseHas('reportes', ['id' => $this->reporteGeneral->id]);
        $this->assertDatabaseHas('seguimiento_reporte', ['id_reporte' => $this->reporteGeneral->id]);
        $this->assertDatabaseHas('cargos', ['id' => $cargo->id, 'id_reporte' => $this->reporteGeneral->id]);
        $this->assertDatabaseHas('pagos', ['id' => $pago->id, 'id_cargo' => $cargo->id]);
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/reportes/'.$this->reporteGeneral->id)->assertOk();
    }

    public function test_residente_puede_crear_reportes_abiertos_en_su_lote_y_generales(): void
    {
        Sanctum::actingAs($this->residente);
        foreach ([$this->lote->id, null] as $lote) {
            $this->postJson('/api/reportes', array_replace($this->datosReporte(), ['id_lote' => $lote]))
                ->assertCreated()->assertJsonPath('reporte.estatus', 'abierto')
                ->assertJsonPath('reporte.id_usuario', $this->residente->id);
        }
        $this->assertDatabaseCount('reportes', 5);
        $this->assertDatabaseCount('cargos', 0);
    }

    public function test_residente_no_puede_forzar_estado_ni_desactivar_al_crear(): void
    {
        Sanctum::actingAs($this->residente);
        foreach (['resuelto', 'en_proceso', 'cerrado', 'cancelado'] as $estatus) {
            $this->postJson('/api/reportes', array_replace($this->datosReporte(), ['estatus' => $estatus]))
                ->assertForbidden();
        }
        $this->postJson('/api/reportes', array_replace($this->datosReporte(), ['activo' => false]))->assertForbidden();
        $this->assertDatabaseCount('reportes', 3);
        $this->assertDatabaseCount('cargos', 0);
    }

    public function test_residente_no_puede_reportar_un_lote_ajeno_o_con_asignacion_inactiva(): void
    {
        Sanctum::actingAs($this->residente);
        $this->postJson('/api/reportes', array_replace($this->datosReporte(), ['id_lote' => $this->otroLote->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('id_lote');
        LoteUsuario::where('id_usuario', $this->residente->id)->update(['activo' => false]);
        $this->postJson('/api/reportes', $this->datosReporte())
            ->assertUnprocessable()->assertJsonValidationErrors('id_lote');
        $this->assertDatabaseCount('reportes', 3);
    }

    public function test_residente_consulta_sus_reportes_y_lote_pero_no_los_del_vecino(): void
    {
        Sanctum::actingAs($this->residente);
        $lista = $this->getJson('/api/reportes')->assertOk()->assertJsonCount(2)->json();
        $this->assertEqualsCanonicalizing([$this->reporteLote->id, $this->reporteGeneral->id], array_column($lista, 'id'));
        foreach ([$this->reporteLote, $this->reporteGeneral] as $reporte) {
            $this->getJson('/api/reportes/'.$reporte->id)->assertOk();
            $this->getJson('/api/seguimiento-reporte?id_reporte='.$reporte->id)->assertOk()->assertJsonCount(1);
        }
        $this->getJson('/api/reportes/'.$this->reporteVecino->id)->assertNotFound();
        $this->getJson('/api/reportes/lote/'.$this->otroLote->id)->assertOk()->assertExactJson([]);
        $this->getJson('/api/seguimiento-reporte?id_reporte='.$this->reporteVecino->id)->assertOk()->assertExactJson([]);
        $seguimiento = SeguimientoReporte::where('id_reporte', $this->reporteVecino->id)->firstOrFail();
        $this->getJson('/api/seguimiento-reporte/'.$seguimiento->id)->assertNotFound();
    }

    public function test_al_desactivar_asignacion_deja_de_ver_reportes_del_lote_creados_por_admin(): void
    {
        Sanctum::actingAs($this->residente);
        LoteUsuario::where('id_usuario', $this->residente->id)->update(['activo' => false]);
        $this->getJson('/api/reportes/'.$this->reporteLote->id)->assertNotFound();
        $this->getJson('/api/reportes')->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $this->reporteGeneral->id);
    }

    public function test_administrador_conserva_gestion_de_reportes_y_seguimientos(): void
    {
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/reportes')->assertOk()->assertJsonCount(3);
        $this->putJson('/api/reportes/'.$this->reporteLote->id, ['estatus' => 'en_proceso'])->assertOk();
        $this->postJson('/api/seguimiento-reporte', [
            'id_reporte' => $this->reporteLote->id, 'comentario' => 'Atendiendo', 'estatus' => 'en_proceso',
        ])->assertCreated();
        $this->assertSame('en_proceso', $this->reporteLote->fresh()->estatus);
    }

    public function test_vigilantes_roles_desconocidos_e_inactivos_no_acceden_a_reportes(): void
    {
        foreach ([[3, true], [999, true], [1, false], [2, false]] as [$rol, $activo]) {
            $this->residente->id_rol = $rol;
            $this->residente->activo = $activo;
            Sanctum::actingAs($this->residente);
            foreach (['reportes', 'reportes/'.$this->reporteLote->id, 'reportes/lote/'.$this->lote->id,
                'seguimiento-reporte?id_reporte='.$this->reporteLote->id, 'seguimiento-reporte/1'] as $ruta) {
                $this->getJson('/api/'.$ruta)->assertForbidden();
            }
            $this->postJson('/api/reportes', $this->datosReporte())->assertForbidden();
        }
        $this->assertDatabaseCount('reportes', 3);
    }

    public function test_endpoint_de_alertas_conserva_registro_independiente_sin_crear_reporte(): void
    {
        Sanctum::actingAs($this->residente);
        $id = $this->postJson('/api/alertas-panico')->assertCreated()->json('alerta');
        $this->assertDatabaseHas('alertas_panico', ['id' => $id, 'id_usuario' => $this->residente->id, 'estatus' => 'activa']);
        $this->assertDatabaseCount('reportes', 3);
        $this->getJson('/api/alertas-panico')->assertForbidden();
        $this->patchJson('/api/alertas-panico/'.$id.'/atender')->assertForbidden();
        $this->assertSame('activa', AlertaPanico::findOrFail($id)->estatus);
    }

    public function test_administrador_y_vigilante_pueden_ver_y_atender_alertas(): void
    {
        foreach ([$this->admin, $this->vigilante] as $usuario) {
            $alerta = AlertaPanico::create([
                'id_usuario' => $this->residente->id, 'id_fraccionamiento' => $this->residente->id_fraccionamiento,
                'estatus' => 'activa',
            ]);
            Sanctum::actingAs($usuario);
            $this->getJson('/api/alertas-panico')->assertOk()->assertJsonFragment(['id' => $alerta->id]);
            $this->patchJson('/api/alertas-panico/'.$alerta->id.'/atender')->assertOk();
            $this->assertSame('atendida', $alerta->fresh()->estatus);
            $this->postJson('/api/alertas-panico')->assertForbidden();
        }
    }

    public function test_alertas_rechazan_roles_desconocidos_e_inactivos_y_visitantes(): void
    {
        foreach (['GET' => '/api/alertas-panico', 'POST' => '/api/alertas-panico', 'PATCH' => '/api/alertas-panico/1/atender'] as $metodo => $ruta) {
            $this->json($metodo, $ruta)->assertUnauthorized();
        }
        foreach ([[999, true], [1, false], [2, false], [3, false]] as [$rol, $activo]) {
            $this->residente->id_rol = $rol;
            $this->residente->activo = $activo;
            Sanctum::actingAs($this->residente);
            $this->getJson('/api/alertas-panico')->assertForbidden();
            $this->postJson('/api/alertas-panico')->assertForbidden();
            $this->patchJson('/api/alertas-panico/1/atender')->assertForbidden();
        }
        $this->assertDatabaseCount('alertas_panico', 0);
    }
}
