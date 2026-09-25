<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistroLegalTest extends TestCase
{
    use RefreshDatabase;

    private function datos(): array
    {
        return [
            'nombre' => 'Ana', 'apellido_paterno' => 'Prueba',
            'email' => 'legal@example.test', 'password' => 'ClaveDePrueba123!',
            'nombre_fraccionamiento' => 'Fraccionamiento de prueba',
            'acepta_terminos' => true, 'acepta_privacidad' => true,
            'terminos_version' => '0.1', 'privacidad_version' => '0.1-borrador',
        ];
    }

    public function test_rechaza_aceptaciones_ausentes_o_falsas_sin_crear_cuentas(): void
    {
        foreach (['acepta_terminos', 'acepta_privacidad'] as $campo) {
            foreach ([null, false] as $valor) {
                $datos = $this->datos();
                if ($valor === null) {
                    unset($datos[$campo]);
                } else {
                    $datos[$campo] = $valor;
                }
                $this->postJson('/api/auth/registro', $datos)
                    ->assertUnprocessable()->assertJsonValidationErrors($campo);
                $this->assertDatabaseCount('usuarios', 0);
                $this->assertDatabaseCount('fraccionamientos', 0);
            }
        }
    }

    public function test_rechaza_versiones_desactualizadas(): void
    {
        foreach (['terminos_version', 'privacidad_version'] as $campo) {
            $datos = $this->datos();
            $datos[$campo] = 'anterior';
            $this->postJson('/api/auth/registro', $datos)
                ->assertUnprocessable()->assertJsonValidationErrors($campo);
            $this->assertDatabaseCount('usuarios', 0);
        }
    }

    public function test_registra_fecha_del_servidor_y_versiones_aceptadas(): void
    {
        Plan::create(['nombre' => 'Gratis', 'slug' => 'gratis', 'precio' => 0, 'activo' => true]);
        Rol::create(['nombre' => 'Administrador', 'descripcion' => 'Administración']);
        $this->freezeTime();
        $datos = $this->datos();
        $datos['terminos_aceptados_at'] = '2000-01-01 00:00:00';
        $this->postJson('/api/auth/registro', $datos)->assertCreated();
        $usuario = Usuario::where('email', $datos['email'])->firstOrFail();
        $this->assertSame(now()->toDateTimeString(), $usuario->terminos_aceptados_at);
        $this->assertSame(now()->toDateTimeString(), $usuario->privacidad_aceptada_at);
        $this->assertSame('0.1', $usuario->terminos_version);
        $this->assertSame('0.1-borrador', $usuario->privacidad_version);
    }
}