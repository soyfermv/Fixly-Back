<?php

namespace Tests\Feature;

use App\Models\Fraccionamiento;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class ApiReparacionesTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/integraciones/v1/usuarios';

    private const TOKEN = 'credencial-ficticia-de-pruebas';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config([
            'integraciones.reparaciones.token_hash' => hash('sha256', self::TOKEN),
            'integraciones.reparaciones.expires_at' => now()->addDay()->format('Y-m-d\TH:i:sP'),
        ]);
    }

    private function crearUsuario(string $rol = 'Residente', ?Fraccionamiento $fracc = null, array $datos = []): Usuario
    {
        $fracc ??= Fraccionamiento::create(['nombre' => 'Los Olivos', 'activo' => true]);
        $registroRol = Rol::firstOrCreate(['nombre' => $rol], ['descripcion' => $rol]);

        return Usuario::create(array_merge([
            'nombre' => 'Ana', 'apellido_paterno' => 'López', 'apellido_materno' => 'Pérez',
            'email' => 'persona-'.Usuario::count().'@example.test', 'telefono' => '9991234567',
            'password' => 'password', 'id_fraccionamiento' => $fracc->id,
            'id_rol' => $registroRol->id, 'activo' => true,
        ], $datos));
    }

    private function headers(string $token = self::TOKEN): array
    {
        return ['Authorization' => 'Bearer '.$token];
    }

    public function test_listado_global_con_campos_exactos_y_todos_los_roles(): void
    {
        $admin = $this->crearUsuario('Administrador');
        $otro = Fraccionamiento::create(['nombre' => 'Las Palmas', 'activo' => true]);
        $residente = $this->crearUsuario('Residente', $otro);
        $vigilante = $this->crearUsuario('Vigilante', $otro, ['apellido_paterno' => ' ', 'apellido_materno' => null]);

        $esperados = collect([$admin, $residente, $vigilante])->map(fn ($usuario) => [
            'id' => $usuario->id,
            'nombre' => $usuario->id === $vigilante->id ? 'Ana' : 'Ana López Pérez',
            'rol' => ['id' => $usuario->rol->id, 'nombre' => $usuario->rol->nombre],
            'fraccionamiento' => ['id' => $usuario->fraccionamiento->id, 'nombre' => $usuario->fraccionamiento->nombre],
        ])->all();

        $this->getJson(self::URL, $this->headers())->assertOk()->assertExactJson([
            'data' => $esperados,
            'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 50, 'total' => 3],
        ])->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_excluye_usuarios_y_fraccionamientos_desactivados(): void
    {
        $activo = $this->crearUsuario();
        $this->crearUsuario(datos: ['activo' => false]);
        $fracc = Fraccionamiento::create(['nombre' => 'Desactivado', 'activo' => false]);
        $this->crearUsuario(fracc: $fracc);

        $this->getJson(self::URL, $this->headers())->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $activo->id)->assertJsonPath('meta.total', 1);
    }

    public function test_paginacion_estable_y_paginas_vacias(): void
    {
        $primero = $this->crearUsuario();
        $segundo = $this->crearUsuario();
        $this->getJson(self::URL.'?page=1&per_page=1', $this->headers())->assertOk()
            ->assertJsonPath('data.0.id', $primero->id)->assertJsonPath('meta.last_page', 2);
        $this->getJson(self::URL.'?page=2&per_page=1', $this->headers())->assertOk()
            ->assertJsonPath('data.0.id', $segundo->id)->assertJsonPath('meta.current_page', 2);
        $this->getJson(self::URL.'?page=3&per_page=1', $this->headers())->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_listado_vacio(): void
    {
        $this->getJson(self::URL, $this->headers())->assertOk()->assertExactJson([
            'data' => [], 'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 50, 'total' => 0],
        ]);
    }

    public function test_valida_parametros_y_respeta_maximo(): void
    {
        foreach (['page=0', 'page=-1', 'page=abc', 'page[]=1', 'page=', 'per_page=0', 'per_page=101', 'per_page=1.5', 'per_page='] as $query) {
            $this->getJson(self::URL.'?'.$query, $this->headers())->assertUnprocessable()
                ->assertHeader('Cache-Control', 'no-store, private')->assertJsonStructure(['message', 'errors']);
        }
        $this->getJson(self::URL.'?per_page=100', $this->headers())->assertOk()->assertJsonPath('meta.per_page', 100);
    }

    public function test_rechaza_credenciales_ausentes_incorrectas_y_vencidas(): void
    {
        $this->getJson(self::URL)->assertUnauthorized()->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson(self::URL, $this->headers('incorrecta'))->assertUnauthorized();
        config(['integraciones.reparaciones.expires_at' => now()->format('Y-m-d\TH:i:sP')]);
        $this->getJson(self::URL, $this->headers())->assertUnauthorized();
    }

    public function test_configuracion_incompleta_o_invalida_cierra_el_acceso(): void
    {
        foreach ([null, '', 'incorrecto'] as $hash) {
            config(['integraciones.reparaciones.token_hash' => $hash]);
            $this->getJson(self::URL, $this->headers())->assertStatus(503)
                ->assertExactJson(['message' => 'Integración no disponible'])->assertHeader('Cache-Control', 'no-store, private');
        }
        config(['integraciones.reparaciones.token_hash' => hash('sha256', self::TOKEN)]);
        foreach ([null, '', 'mañana', '2027-02-30T00:00:00+00:00'] as $expiry) {
            config(['integraciones.reparaciones.expires_at' => $expiry]);
            $this->getJson(self::URL, $this->headers())->assertStatus(503);
        }
    }

    public function test_credenciales_de_sanctum_no_acceden_al_listado_global(): void
    {
        $admin = $this->crearUsuario('Administrador');
        $token = $admin->createToken('auth_token')->plainTextToken;
        $this->getJson(self::URL, $this->headers($token))->assertUnauthorized();
    }

    public function test_credencial_externa_no_autentica_rutas_internas_ni_escrituras(): void
    {
        foreach (['/api/user', '/api/usuarios', '/api/perfil'] as $url) {
            $this->getJson($url, $this->headers())->assertUnauthorized();
        }
        $this->postJson('/api/usuarios', [], $this->headers())->assertUnauthorized();
        $this->putJson('/api/usuarios/1', [], $this->headers())->assertUnauthorized();
        $this->deleteJson('/api/usuarios/1', [], $this->headers())->assertUnauthorized();
        $this->assertDatabaseCount('usuarios', 0);
        $this->postJson(self::URL, [], $this->headers())->assertStatus(405);
    }

    public function test_rotacion_y_revocacion(): void
    {
        config(['integraciones.reparaciones.token_hash' => hash('sha256', 'nuevo-token')]);
        $this->getJson(self::URL, $this->headers())->assertUnauthorized();
        $this->getJson(self::URL, $this->headers('nuevo-token'))->assertOk();
        config(['integraciones.reparaciones.token_hash' => null]);
        $this->getJson(self::URL, $this->headers('nuevo-token'))->assertStatus(503);
    }

    public function test_limite_por_integracion_se_comparte_entre_ips(): void
    {
        for ($i = 0; $i < 60; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.1'])->getJson(self::URL, $this->headers())->assertOk();
        }
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.2'])->getJson(self::URL, $this->headers())
            ->assertStatus(429)->assertHeader('Retry-After')->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_limite_por_ip_antes_de_autenticar(): void
    {
        for ($i = 0; $i < 120; $i++) {
            $this->getJson(self::URL)->assertUnauthorized();
        }
        $this->getJson(self::URL)->assertStatus(429)->assertHeader('Retry-After')->assertHeader('Cache-Control', 'no-store, private');
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.3'])->getJson(self::URL)->assertUnauthorized();
    }

    public function test_comando_genera_credencial_sin_activarla_ni_persistirla(): void
    {
        $configAnterior = config('integraciones.reparaciones');
        $this->freezeTime();
        $this->assertSame(0, Artisan::call('integraciones:generar-token-reparaciones'));
        $output = Artisan::output();
        preg_match('/TOKEN_DE_INTEGRACION=([a-f0-9]{64})/', $output, $match);
        $this->assertCount(2, $match);
        $this->assertStringContainsString('REPARACIONES_API_TOKEN_HASH='.hash('sha256', $match[1]), $output);
        $this->assertStringContainsString('REPARACIONES_API_TOKEN_EXPIRES_AT='.now()->utc()->addDays(90)->format('Y-m-d\TH:i:sP'), $output);
        $this->assertSame($configAnterior, config('integraciones.reparaciones'));
        $this->assertDatabaseCount('usuarios', 0);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }
}
