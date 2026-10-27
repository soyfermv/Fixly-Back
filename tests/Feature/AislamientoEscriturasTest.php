<?php

namespace Tests\Feature;

use App\Models\{EstatusLote, Fraccionamiento, Lote, LoteUsuario, Reporte, Rol, SeguimientoReporte, TipoResidente, Usuario};
use App\Services\CloudinaryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use Mockery;
use PHPUnit\Framework\Attributes\{PreserveGlobalState, RunInSeparateProcess};
use Tests\TestCase;

class AislamientoEscriturasTest extends TestCase
{
    use RefreshDatabase;

    private array $fraccionamientos;

    protected function setUp(): void
    {
        parent::setUp();

        Rol::create(['nombre' => 'Administrador', 'descripcion' => 'Prueba']);
        EstatusLote::create(['nombre' => 'Activo']);
        TipoResidente::create(['nombre' => 'Propietario', 'activo' => true]);
        TipoResidente::create(['nombre' => 'Inquilino', 'activo' => true]);
        $this->fraccionamientos = [$this->crearFraccionamiento('A'), $this->crearFraccionamiento('B')];
    }

    private function crearFraccionamiento(string $nombre): array
    {
        $fraccionamiento = Fraccionamiento::create(['nombre' => $nombre, 'activo' => true]);
        $usuario = Usuario::create([
            'nombre' => $nombre, 'email' => strtolower($nombre).'@example.test',
            'password' => 'ClaveDePrueba123!', 'id_rol' => 1,
            'id_fraccionamiento' => $fraccionamiento->id, 'activo' => true,
        ]);
        $lote = Lote::create([
            'numero' => $nombre, 'id_statuslote' => 1,
            'id_fraccionamiento' => $fraccionamiento->id, 'activo' => true,
        ]);
        $asignacion = LoteUsuario::create([
            'id_lote' => $lote->id, 'id_usuario' => $usuario->id,
            'id_tipo_residente' => 1, 'activo' => true,
        ]);
        $reporte = Reporte::create([
            'id_fraccionamiento' => $fraccionamiento->id, 'id_usuario' => $usuario->id,
            'id_lote' => $lote->id, 'titulo' => $nombre, 'descripcion' => $nombre,
            'fecha_reporte' => now(), 'estatus' => 'abierto',
        ]);
        $seguimiento = SeguimientoReporte::create([
            'id_fraccionamiento' => $fraccionamiento->id, 'id_usuario' => $usuario->id,
            'id_reporte' => $reporte->id, 'comentario' => $nombre, 'estatus' => 'abierto',
        ]);

        return compact('usuario', 'lote', 'asignacion', 'reporte', 'seguimiento');
    }

    public function test_admin_actualiza_solo_su_foto_desde_perfil(): void
    {
        $propio = $this->fraccionamientos[0]['usuario'];
        $ajeno = $this->fraccionamientos[1]['usuario'];
        $cloudinary = Mockery::mock(CloudinaryService::class);
        $cloudinary->shouldReceive('subir')->once()->with(Mockery::any(), 'usuarios')
            ->andReturn('https://example.test/admin.jpg');
        $this->app->instance(CloudinaryService::class, $cloudinary);
        Sanctum::actingAs($propio);

        $this->post('/api/perfil', [
            'id' => $ajeno->id,
            'foto_perfil' => UploadedFile::fake()->createWithContent('perfil.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j5WQAAAAASUVORK5CYII=')),
        ], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('usuario.foto_perfil', 'https://example.test/admin.jpg');

        $this->assertSame('https://example.test/admin.jpg', $propio->fresh()->foto_perfil);
        $this->assertNull($ajeno->fresh()->foto_perfil);
    }

    public function test_cambiar_tipo_actualiza_la_asignacion_y_desactiva_duplicados(): void
    {
        $propio = $this->fraccionamientos[0];
        $duplicado = LoteUsuario::create([
            'id_lote' => $propio['lote']->id,
            'id_usuario' => $propio['usuario']->id,
            'id_tipo_residente' => 2,
            'activo' => true,
        ]);
        Sanctum::actingAs($propio['usuario']);

        $this->putJson('/api/lotes-usuarios/'.$propio['asignacion']->id, [
            'id_tipo_residente' => 2, 'activo' => true,
        ])->assertOk();

        $this->assertSame(2, (int) $propio['asignacion']->fresh()->id_tipo_residente);
        $this->assertTrue($propio['asignacion']->fresh()->activo);
        $this->assertFalse($duplicado->fresh()->activo);
        $this->assertSame(1, LoteUsuario::where('id_lote', $propio['lote']->id)
            ->where('id_usuario', $propio['usuario']->id)->where('activo', true)->count());
    }

    public function test_no_se_pueden_editar_ni_desactivar_asignaciones_ajenas(): void
    {
        foreach ($this->fraccionamientos as $indice => $propio) {
            $ajeno = $this->fraccionamientos[1 - $indice];
            $antes = $ajeno['asignacion']->fresh()->getAttributes();
            Sanctum::actingAs($propio['usuario']);

            $this->putJson('/api/lotes-usuarios/'.$ajeno['asignacion']->id, [
                'activo' => false, 'id_tipo_residente' => 2,
                'id_fraccionamiento' => $ajeno['usuario']->id_fraccionamiento,
            ])->assertNotFound();
            $this->deleteJson('/api/lotes-usuarios/'.$ajeno['asignacion']->id)->assertNotFound();
            $this->assertSame($antes, $ajeno['asignacion']->fresh()->getAttributes());
        }
    }

    public function test_no_se_pueden_editar_ni_eliminar_seguimientos_ajenos(): void
    {
        foreach ($this->fraccionamientos as $indice => $propio) {
            $ajeno = $this->fraccionamientos[1 - $indice];
            $antes = $ajeno['seguimiento']->fresh()->getAttributes();
            Sanctum::actingAs($propio['usuario']);

            $this->putJson('/api/seguimiento-reporte/'.$ajeno['seguimiento']->id, [
                'comentario' => 'Cambio no autorizado', 'estatus' => 'cerrado',
                'id_fraccionamiento' => $ajeno['usuario']->id_fraccionamiento,
            ])->assertNotFound();
            $this->deleteJson('/api/seguimiento-reporte/'.$ajeno['seguimiento']->id)->assertNotFound();
            $this->assertSame($antes, $ajeno['seguimiento']->fresh()->getAttributes());
            $this->assertSame('abierto', $ajeno['reporte']->fresh()->estatus);
        }
    }

    public function test_asignaciones_propias_conservan_edicion_y_desactivacion(): void
    {
        foreach ($this->fraccionamientos as $propio) {
            Sanctum::actingAs($propio['usuario']);
            $ruta = '/api/lotes-usuarios/'.$propio['asignacion']->id;

            $this->putJson($ruta, ['id_tipo_residente' => 2])->assertOk()
                ->assertJsonPath('data.id_tipo_residente', 2);
            $this->assertSame(2, $propio['asignacion']->fresh()->id_tipo_residente);
            $this->deleteJson($ruta)->assertOk();
            $this->assertFalse($propio['asignacion']->fresh()->activo);
        }
    }

    public function test_seguimientos_propios_conservan_edicion_y_eliminacion(): void
    {
        foreach ($this->fraccionamientos as $propio) {
            Sanctum::actingAs($propio['usuario']);
            $ruta = '/api/seguimiento-reporte/'.$propio['seguimiento']->id;

            $this->putJson($ruta, ['comentario' => 'Actualizado', 'estatus' => 'en_proceso'])
                ->assertOk()->assertJsonPath('comentario', 'Actualizado');
            $this->assertSame('en_proceso', $propio['seguimiento']->fresh()->estatus);
            $this->deleteJson($ruta)->assertOk();
            $this->assertDatabaseMissing('seguimiento_reporte', ['id' => $propio['seguimiento']->id]);
        }
    }

    public function test_relaciones_entre_fraccionamientos_tambien_se_rechazan(): void
    {
        [$propio, $ajeno] = $this->fraccionamientos;
        Sanctum::actingAs($propio['usuario']);

        // Comprobar ambos extremos de las relaciones, incluso ante datos previos inconsistentes.
        $propio['asignacion']->update(['id_usuario' => $ajeno['usuario']->id]);
        $ajeno['asignacion']->update(['id_usuario' => $propio['usuario']->id]);
        $propio['seguimiento']->update(['id_reporte' => $ajeno['reporte']->id]);
        $ajeno['seguimiento']->update(['id_reporte' => $propio['reporte']->id]);

        foreach ($this->fraccionamientos as $datos) {
            foreach (['lotes-usuarios' => 'asignacion', 'seguimiento-reporte' => 'seguimiento'] as $recurso => $clave) {
                $antes = $datos[$clave]->fresh()->getAttributes();
                $ruta = '/api/'.$recurso.'/'.$datos[$clave]->id;
                $this->putJson($ruta, ['activo' => false, 'comentario' => 'Ajeno'])->assertNotFound();
                $this->deleteJson($ruta)->assertNotFound();
                $this->assertSame($antes, $datos[$clave]->fresh()->getAttributes());
            }
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_rechazo_ocurre_antes_de_subir_o_eliminar_imagenes(): void
    {
        // Sustituir el servicio creado con new para impedir llamadas reales a Cloudinary.
        $cloudinary = Mockery::mock('overload:'.CloudinaryService::class);
        $cloudinary->shouldNotReceive('__construct');
        $cloudinary->shouldNotReceive('subir');
        $cloudinary->shouldNotReceive('eliminar');

        [$propio, $ajeno] = $this->fraccionamientos;
        $ajeno['seguimiento']->update(['imagen' => 'https://res.cloudinary.com/prueba/image/upload/fixly/seguimientos/ajena.jpg']);
        $antes = $ajeno['seguimiento']->fresh()->getAttributes();
        Sanctum::actingAs($propio['usuario']);
        $ruta = '/api/seguimiento-reporte/'.$ajeno['seguimiento']->id;

        $this->putJson($ruta, ['imagen' => UploadedFile::fake()->create('imagen.jpg', 1, 'image/jpeg')])
            ->assertNotFound();
        $this->deleteJson($ruta)->assertNotFound();
        $this->assertSame($antes, $ajeno['seguimiento']->fresh()->getAttributes());
    }

    public function test_operaciones_requieren_autenticacion(): void
    {
        foreach (['lotes-usuarios', 'seguimiento-reporte'] as $recurso) {
            $this->putJson('/api/'.$recurso.'/1', [])->assertUnauthorized();
            $this->deleteJson('/api/'.$recurso.'/1')->assertUnauthorized();
        }
    }

    public function test_ids_inexistentes_devuelven_404(): void
    {
        Sanctum::actingAs($this->fraccionamientos[0]['usuario']);
        foreach (['lotes-usuarios', 'seguimiento-reporte'] as $recurso) {
            $this->putJson('/api/'.$recurso.'/999999', [])->assertNotFound();
            $this->deleteJson('/api/'.$recurso.'/999999')->assertNotFound();
        }
    }
}
