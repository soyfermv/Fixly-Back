<?php
namespace Tests\Feature;

use App\Models\{Fraccionamiento, Rol, Usuario, Reporte};
use App\Notifications\{EstadoReporteNotification, NuevoAvisoNotification, NuevoCargoNotification, PagoConfirmadoNotification};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PwaNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(): Usuario
    {
        $fracc = Fraccionamiento::create(['nombre' => 'Prueba', 'activo' => true]);
        $rol = Rol::create(['nombre' => 'Administrador', 'descripcion' => 'Prueba']);
        return Usuario::create(['nombre' => 'Prueba', 'email' => 'push@example.com', 'password' => 'password', 'id_fraccionamiento' => $fracc->id, 'id_rol' => $rol->id, 'activo' => true]);
    }

    public function test_suscripcion_y_desvinculacion_del_dispositivo(): void
    {
        Sanctum::actingAs($this->usuario());
        $payload = ['endpoint' => 'https://fcm.googleapis.com/fcm/send/prueba', 'keys' => ['auth' => 'token', 'p256dh' => 'publica']];
        $this->postJson('/api/push/subscribe', $payload)->assertOk();
        $this->postJson('/api/push/subscribe', $payload)->assertOk();
        $this->assertDatabaseCount('push_subscriptions', 1);
        $this->postJson('/api/push/unsubscribe', ['endpoint' => $payload['endpoint']])->assertOk();
        $this->assertDatabaseCount('push_subscriptions', 0);
    }

    public function test_no_admite_suscripciones_sin_autenticacion_o_encoding_invalido(): void
    {
        $this->postJson('/api/push/subscribe', [])->assertUnauthorized();
        Sanctum::actingAs($this->usuario());
        $this->postJson('/api/push/subscribe', ['endpoint' => 'https://fcm.googleapis.com/prueba', 'keys' => ['auth' => 'a', 'p256dh' => 'p'], 'contentEncoding' => 'invalido'])->assertUnprocessable();
    }

    public function test_rutas_de_mantenimiento_no_estan_registradas(): void
    {
        $uris = collect(Route::getRoutes())->map(fn ($route) => $route->uri());
        foreach (['api/run-migrations-xyz', 'api/run-only-migrations-xyz', 'api/disparar-cargos-test'] as $uri) {
            $this->assertFalse($uris->contains($uri));
        }
    }

    public function test_push_no_duplica_campana_y_contiene_destino_por_rol(): void
    {
        $user = $this->usuario();
        $reporte = new Reporte(['titulo' => 'Prueba']);
        $reporte->id = 12;
        $notifications = [new EstadoReporteNotification($reporte, 'resuelto'), new NuevoAvisoNotification('Aviso', 'Texto'), new NuevoCargoNotification('Cargo', 80), new PagoConfirmadoNotification('Cuota', 1000)];
        $routes = ['/reportes?categoria=anteriores&reporte=12', '/avisos', '/pagos', '/pagos'];
        foreach ($notifications as $i => $notification) {
            $this->assertTrue($notification->afterCommit);
            $this->assertNotContains('database', $notification->via($user));
            $this->assertSame($routes[$i], $notification->toWebPush($user, $notification)->toArray()['data']['url']);
        }
        $user->id_rol = 2;
        $this->assertSame('/residente/reportes?categoria=anteriores&reporte=12', $notifications[0]->toWebPush($user, $notifications[0])->toArray()['data']['url']);
    }
}
