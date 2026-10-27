<?php

namespace Tests\Feature;

use App\Models\{Fraccionamiento, Notificacion, Rol, Usuario};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class NotificationHistoryTest extends TestCase
{
    use RefreshDatabase;

    private function cuentas(): array
    {
        foreach (['Administrador', 'Residente'] as $nombre) Rol::create(['nombre' => $nombre, 'descripcion' => 'Prueba']);
        $uno = Fraccionamiento::create(['nombre' => 'Uno', 'activo' => true]);
        $dos = Fraccionamiento::create(['nombre' => 'Dos', 'activo' => true]);
        $cuentas = [];
        foreach ([[1, $uno->id], [2, $uno->id], [2, $uno->id], [1, $dos->id]] as $i => [$rol, $fracc]) {
            $cuentas[] = Usuario::create(['nombre' => 'Cuenta '.$i, 'email' => 'cuenta'.$i.'@example.test',
                'password' => 'password', 'activo' => true, 'id_rol' => $rol, 'id_fraccionamiento' => $fracc]);
        }
        return $cuentas;
    }

    public function test_admin_y_residente_limpian_solo_su_historial_y_conservan_las_nuevas(): void
    {
        $cuentas = $this->cuentas();
        foreach ($cuentas as $cuenta) {
            Notificacion::crearDeAviso($cuenta->id, 'Aviso', 'Prueba');
            Notificacion::crearDePago($cuenta->id, 'Cuota', 100)->update(['leida' => true]);
        }
        foreach ([$cuentas[0], $cuentas[1]] as $cuenta) {
            Sanctum::actingAs($cuenta);
            $hasta = Notificacion::where('id_usuario', $cuenta->id)->max('id');
            $nueva = Notificacion::crearDeAviso($cuenta->id, 'Nueva', 'Llegó durante la confirmación');
            $this->deleteJson('/api/notificaciones', ['hasta_id' => $hasta, 'id_usuario' => $cuentas[2]->id])
                ->assertOk()->assertJsonPath('eliminadas', 2)->assertJsonPath('eliminadas_hasta', $hasta);
            $this->getJson('/api/notificaciones')->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $nueva->id);
            $this->deleteJson('/api/notificaciones', ['hasta_id' => $hasta])->assertOk()->assertJsonPath('eliminadas', 0);
            $this->patchJson('/api/notificaciones/'.$hasta.'/leer')->assertNotFound();
        }
        foreach ([$cuentas[2], $cuentas[3]] as $otra) {
            $this->assertSame(2, Notificacion::where('id_usuario', $otra->id)->count());
        }
    }

    public function test_limpiar_historial_exige_autenticacion_y_limite_valido(): void
    {
        $this->deleteJson('/api/notificaciones', ['hasta_id' => 1])->assertUnauthorized();
        $cuenta = $this->cuentas()[1];
        $notificacion = Notificacion::crearDeAviso($cuenta->id, 'Aviso', 'Prueba');
        Sanctum::actingAs($cuenta);
        foreach ([[], ['hasta_id' => 0], ['hasta_id' => -1], ['hasta_id' => 'texto']] as $datos) {
            $this->deleteJson('/api/notificaciones', $datos)->assertUnprocessable()->assertJsonValidationErrors('hasta_id');
        }
        $this->assertDatabaseHas('notificaciones', ['id' => $notificacion->id]);
    }
}
