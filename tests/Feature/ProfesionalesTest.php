<?php

namespace Tests\Feature;

use App\Models\Usuario;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProfesionalesTest extends TestCase
{
    private const URL = 'https://fixit-backend-1-s9g7.onrender.com/api/v1/professionals*';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.fixit.api_key' => 'clave-ficticia']);
        Http::preventStrayRequests();
    }

    private function autenticar(int $rol = 1, bool $activo = true): void
    {
        $usuario = new Usuario(['nombre' => 'Prueba', 'id_rol' => $rol, 'activo' => $activo]);
        $usuario->id = 1;
        Sanctum::actingAs($usuario);
    }

    public function test_solo_administradores_activos_consultan_el_catalogo(): void
    {
        Http::fake();
        $this->getJson('/api/profesionales')->assertUnauthorized();
        foreach ([[2, true], [3, true], [1, false]] as [$rol, $activo]) {
            $this->autenticar($rol, $activo);
            $this->getJson('/api/profesionales')->assertForbidden();
        }
        Http::assertNothingSent();
    }

    public function test_envia_token_y_pagina_y_limita_los_campos_publicados(): void
    {
        $this->autenticar();
        Http::fake([self::URL => Http::response([
            'data' => [[
                'id' => 3, 'name' => 'Profesional de prueba', 'description' => '',
                'experience_years' => 5, 'average_rating' => 4.8, 'verified' => true,
                'city' => 'Mérida', 'state' => 'Yucatán',
                'profile_photo_url' => 'https://example.test/foto.webp',
                'email' => 'privado@example.test', 'api_key' => 'secreto-ajeno',
            ]],
            'current_page' => 2, 'last_page' => 3, 'per_page' => 20, 'total' => 41,
        ])]);

        $this->getJson('/api/profesionales?page=2')->assertOk()->assertExactJson([
            'data' => [[
                'id' => 3, 'name' => 'Profesional de prueba', 'description' => null,
                'experience_years' => 5, 'average_rating' => 4.8, 'verified' => true,
                'city' => 'Mérida', 'state' => 'Yucatán',
                'profile_photo_url' => 'https://example.test/foto.webp',
            ]],
            'meta' => ['current_page' => 2, 'last_page' => 3, 'per_page' => 20, 'total' => 41],
        ]);
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer clave-ficticia')
            && $request->hasHeader('Accept', 'application/json') && $request['page'] === '2');
    }

    public function test_configuracion_ausente_y_paginacion_invalida_no_llaman_al_proveedor(): void
    {
        $this->autenticar();
        Http::fake();
        config(['services.fixit.api_key' => null]);
        $this->getJson('/api/profesionales')->assertStatus(503);
        $this->getJson('/api/profesionales?page=0')->assertUnprocessable();
        $this->getJson('/api/profesionales?page[]=1')->assertUnprocessable();
        Http::assertNothingSent();
    }

    public function test_respuesta_vacia_y_datos_incompletos(): void
    {
        $this->autenticar();
        Http::fake([self::URL => Http::sequence()
            ->push(['data' => [], 'total' => 0])
            ->push(['data' => [['id' => 4, 'name' => 'Sin foto', 'profile_photo_url' => 'javascript:alert(1)']]])]);
        $this->getJson('/api/profesionales')->assertOk()->assertJsonPath('data', [])->assertJsonPath('meta.total', 0);
        $this->getJson('/api/profesionales')->assertOk()->assertJsonPath('data.0.profile_photo_url', null)
            ->assertJsonPath('data.0.city', null)->assertJsonPath('data.0.verified', false);
    }

    public function test_errores_remotos_y_respuesta_invalida_no_exponen_detalles(): void
    {
        $this->autenticar();
        Http::fake([self::URL => Http::sequence()
            ->push(['message' => 'clave-ficticia'], 401)
            ->push('<html>Error</html>', 500)
            ->push('HTML inesperado', 200)
            ->push(['data' => ['incorrecto' => true]])
            ->push(['data' => [['name' => 'Sin identificador']]])]);
        for ($i = 0; $i < 5; $i++) {
            $response = $this->getJson('/api/profesionales')->assertStatus(502)->assertJsonStructure(['message']);
            $this->assertStringNotContainsString('clave-ficticia', $response->getContent());
        }
    }

    public function test_fallo_de_conexion_devuelve_error_controlado(): void
    {
        $this->autenticar();
        Http::fake([self::URL => Http::failedConnection()]);
        $this->getJson('/api/profesionales')->assertStatus(502)->assertExactJson([
            'message' => 'No se pudo conectar con el listado de profesionales. Intenta de nuevo.',
        ]);
    }
}
