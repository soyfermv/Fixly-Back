<?php

namespace Tests\Feature;

use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private function autenticar(int $rol, bool $activo = true): void
    {
        // No se persiste el usuario: las solicitudes rechazadas no deben modificar datos.
        $usuario = new Usuario([
            'id_rol' => $rol,
            'id_fraccionamiento' => 1,
            'activo' => $activo,
        ]);
        $usuario->id = 1;
        Sanctum::actingAs($usuario);
    }

    public static function accionesAdministrativas(): array
    {
        $casos = [];
        foreach (['usuarios', 'roles', 'permisos', 'residentes'] as $recurso) {
            foreach (['GET', 'POST'] as $metodo) {
                $casos["$metodo $recurso"] = [$metodo, "/api/$recurso"];
            }
            foreach (['GET', 'PUT', 'DELETE'] as $metodo) {
                $casos["$metodo $recurso/1"] = [$metodo, "/api/$recurso/1"];
            }
        }
        foreach (['cargos', 'pagos'] as $recurso) {
            $casos["POST $recurso"] = ['POST', "/api/$recurso"];
            foreach (['PUT', 'DELETE'] as $metodo) {
                $casos["$metodo $recurso/1"] = [$metodo, "/api/$recurso/1"];
            }
        }
        $casos['PATCH usuarios/1'] = ['PATCH', '/api/usuarios/1'];

        foreach (['estatus-lote', 'acciones', 'lotes', 'lotes-usuarios', 'avisos', 'conceptos-pago',
            'tipo-reporte', 'seguimiento-reporte'] as $recurso) {
            $casos["POST $recurso"] = ['POST', "/api/$recurso"];
            foreach (['PUT', 'DELETE'] as $metodo) {
                $casos["$metodo $recurso/1"] = [$metodo, "/api/$recurso/1"];
            }
        }
        foreach (['PUT', 'DELETE'] as $metodo) {
            $casos["$metodo reportes/1"] = [$metodo, '/api/reportes/1'];
        }
        $casos['PATCH estatus-lote/1'] = ['PATCH', '/api/estatus-lote/1'];
        $casos['PUT fraccionamiento'] = ['PUT', '/api/fraccionamiento'];
        $casos['POST imagen'] = ['POST', '/api/fraccionamiento/imagen'];
        $casos['DELETE imagen'] = ['DELETE', '/api/fraccionamiento/imagen'];
        $casos['POST plano'] = ['POST', '/api/fraccionamiento/plano'];
        $casos['POST asignar-lotes'] = ['POST', '/api/conceptos-pago/1/asignar-lotes'];
        $casos['GET dashboard'] = ['GET', '/api/dashboard/2026'];
        $casos['GET bitacoras'] = ['GET', '/api/bitacoras'];

        return $casos;
    }

    #[DataProvider('accionesAdministrativas')]
    public function test_residente_no_puede_realizar_acciones_administrativas(string $metodo, string $ruta): void
    {
        $this->autenticar(2);
        $this->json($metodo, $ruta, ['id_rol' => 1])->assertForbidden();
        $this->assertDatabaseCount('pagos', 0);
        $this->assertDatabaseCount('usuarios', 0);
    }

    public function test_residente_conserva_consulta_financiera_y_perfil(): void
    {
        $this->autenticar(2);
        $this->getJson('/api/cargos')->assertOk()->assertExactJson([]);
        $this->getJson('/api/pagos')->assertOk()->assertExactJson([]);
        $this->getJson('/api/perfil')->assertOk();
    }

    public function test_administrador_conserva_acceso_y_validacion_de_escritura(): void
    {
        $this->autenticar(1);
        foreach (['usuarios', 'roles', 'permisos', 'residentes', 'cargos', 'pagos'] as $recurso) {
            $this->getJson("/api/$recurso")->assertOk();
            $this->postJson("/api/$recurso", [])->assertUnprocessable();
        }
    }

    public function test_vigilante_y_rol_desconocido_no_reciben_acceso_administrativo_o_financiero(): void
    {
        foreach ([3, 999] as $rol) {
            $this->autenticar($rol);
            foreach (['usuarios', 'roles', 'permisos', 'residentes', 'cargos', 'pagos'] as $recurso) {
                $this->getJson("/api/$recurso")->assertForbidden();
            }
        }
    }

    public function test_nuevas_operaciones_administrativas_rechazan_vigilantes_roles_desconocidos_e_inactivos(): void
    {
        foreach ([[3, true], [999, true], [1, false], [2, false], [3, false]] as [$rol, $activo]) {
            $this->autenticar($rol, $activo);
            foreach (self::accionesAdministrativas() as [$metodo, $ruta]) {
                $this->json($metodo, $ruta, [])->assertForbidden();
            }
        }
        $this->assertDatabaseCount('usuarios', 0);
        $this->assertDatabaseCount('reportes', 0);
        $this->assertDatabaseCount('alertas_panico', 0);
    }

    public function test_administrador_conserva_validacion_en_las_nuevas_altas(): void
    {
        $this->autenticar(1);
        foreach (['estatus-lote', 'acciones', 'lotes', 'lotes-usuarios', 'avisos', 'conceptos-pago',
            'tipo-reporte', 'reportes', 'seguimiento-reporte', 'fraccionamiento/imagen', 'fraccionamiento/plano'] as $recurso) {
            $this->postJson('/api/'.$recurso, [])->assertUnprocessable();
        }
    }

    public function test_usuario_inactivo_no_recibe_acceso_a_los_recursos_protegidos(): void
    {
        $this->autenticar(1, false);
        $this->getJson('/api/usuarios')->assertForbidden();
        $this->getJson('/api/cargos')->assertForbidden();
        $this->postJson('/api/pagos', [])->assertForbidden();
    }

    public function test_visitante_necesita_autenticarse(): void
    {
        $this->getJson('/api/usuarios')->assertUnauthorized();
        $this->getJson('/api/pagos')->assertUnauthorized();
        $this->postJson('/api/cargos', [])->assertUnauthorized();
    }
}
