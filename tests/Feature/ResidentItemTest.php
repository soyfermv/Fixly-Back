<?php

namespace Tests\Feature;

use App\Models\{Aviso, Fraccionamiento, Notificacion, ResidentItemState, Rol, Usuario};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Bus, Notification};
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ResidentItemTest extends TestCase
{
    use RefreshDatabase;

    private function resident(): Usuario
    {
        Rol::unguarded(fn () => Rol::firstOrCreate(['id' => 2], ['nombre' => 'Residente', 'descripcion' => 'Residente']));
        $fracc = Fraccionamiento::create(['nombre' => 'Prueba', 'activo' => true]);
        return Usuario::create(['nombre' => 'Prueba', 'email' => uniqid().'@example.com', 'password' => 'password', 'id_fraccionamiento' => $fracc->id, 'id_rol' => 2, 'activo' => true]);
    }

    private function aviso(Usuario $user): Aviso
    {
        return Aviso::create(['id_usuario' => $user->id, 'id_fraccionamiento' => $user->id_fraccionamiento, 'titulo' => 'Agua', 'descripcion' => 'Mantenimiento', 'fecha' => now(), 'fecha_expiracion' => now()->addDays(3), 'activo' => true]);
    }

    public function test_archivar_es_personal_y_no_borra_el_aviso(): void
    {
        $user = $this->resident();
        $aviso = $this->aviso($user);
        Sanctum::actingAs($user);
        $this->patchJson('/api/mi-actividad/aviso/'.$aviso->id, ['archivado' => true])->assertOk();
        $this->assertDatabaseHas('avisos', ['id' => $aviso->id]);
        $other = $this->resident();
        Sanctum::actingAs($other);
        $this->getJson('/api/mi-actividad')->assertExactJson([]);
        $this->patchJson('/api/mi-actividad/aviso/'.$aviso->id, ['archivado' => true])->assertNotFound();
    }

    public function test_recordatorio_se_envia_una_vez_y_archivar_lo_cancela(): void
    {
        Notification::fake();
        Bus::fake();
        $user = $this->resident();
        $aviso = $this->aviso($user);
        Sanctum::actingAs($user);
        $this->patchJson('/api/mi-actividad/aviso/'.$aviso->id, ['recordar_en' => now()->addHour()->toISOString()])->assertOk();
        $this->travel(61)->minutes();
        $this->artisan('residentes:recordatorios')->assertSuccessful();
        $this->artisan('residentes:recordatorios')->assertSuccessful();
        $this->assertSame(1, Notificacion::where('id_usuario', $user->id)->count());
        $this->patchJson('/api/mi-actividad/aviso/'.$aviso->id, ['recordar_en' => now()->addHour()->toISOString()])->assertOk();
        $this->patchJson('/api/mi-actividad/aviso/'.$aviso->id, ['archivado' => true])->assertOk();
        $this->assertNull(ResidentItemState::first()->recordar_en);
    }

    public function test_no_permite_recordar_despues_de_finalizar_o_en_el_pasado(): void
    {
        $user = $this->resident();
        $aviso = $this->aviso($user);
        Sanctum::actingAs($user);
        foreach ([now()->subMinute(), now()->addDays(5)] as $fecha) {
            $this->patchJson('/api/mi-actividad/aviso/'.$aviso->id, ['recordar_en' => $fecha->toISOString()])->assertUnprocessable();
        }
    }

    public function test_borrar_todos_es_personal_cancela_recordatorios_y_conserva_avisos_nuevos(): void
    {
        $user = $this->resident();
        $aviso = $this->aviso($user);
        $other = $this->resident();
        $other->update(['id_fraccionamiento' => $user->id_fraccionamiento]);
        Sanctum::actingAs($user);
        $this->patchJson('/api/mi-actividad/aviso/'.$aviso->id, ['recordar_en' => now()->addHour()->toISOString()])->assertOk();
        $this->deleteJson('/api/mi-actividad/avisos')->assertOk();
        Sanctum::actingAs($user->fresh());
        $this->getJson('/api/avisos')->assertOk()->assertJsonCount(0);
        $this->getJson('/api/avisos/'.$aviso->id)->assertNotFound();
        $this->patchJson('/api/mi-actividad/aviso/'.$aviso->id, ['archivado' => false])->assertNotFound();
        $this->assertNull(ResidentItemState::first()->recordar_en);
        $this->assertDatabaseHas('avisos', ['id' => $aviso->id]);
        Sanctum::actingAs($other);
        $this->getJson('/api/avisos')->assertOk()->assertJsonCount(1);
        $nuevo = $this->aviso($user);
        Sanctum::actingAs($user->fresh());
        $this->getJson('/api/avisos')->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $nuevo->id);
    }
}
