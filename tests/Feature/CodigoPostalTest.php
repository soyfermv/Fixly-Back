<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CodigoPostalTest extends TestCase
{
    public function test_postali_adapta_colonias_y_reutiliza_cache(): void
    {
        Http::preventStrayRequests();
        Http::fake(['postali.app/*' => Http::response([
            'cp' => '06700', 'estado' => 'Ciudad de México', 'municipio' => 'Cuauhtémoc',
            'asentamientos' => [['nombre' => 'Roma Norte'], ['nombre' => 'Roma Norte'], ['nombre' => '']],
        ])]);
        for ($i = 0; $i < 2; $i++) {
            $this->getJson('/api/codigo-postal/06700')->assertOk()->assertExactJson([
                'estado' => 'Ciudad de México', 'municipio' => 'Cuauhtémoc', 'colonias' => ['Roma Norte'],
            ]);
        }
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->url() === 'https://postali.app/api/v1/mx/cp/06700');
    }

    public function test_codigo_invalido_no_consulta_proveedor(): void
    {
        Http::fake();
        $this->getJson('/api/codigo-postal/1234')->assertOk()->assertJsonPath('colonias', []);
        Http::assertNothingSent();
    }

    public function test_codigo_inexistente_devuelve_lista_vacia(): void
    {
        Http::fake(['postali.app/*' => Http::response([], 404)]);
        $this->getJson('/api/codigo-postal/00000')->assertOk()->assertJsonPath('colonias', []);
    }

    public function test_fallo_no_se_guarda_en_cache(): void
    {
        Http::fake(['postali.app/*' => Http::sequence()->push([], 503)->push([
            'cp' => '06700', 'estado' => 'Ciudad de México', 'municipio' => 'Cuauhtémoc',
            'asentamientos' => [['nombre' => 'Roma Norte']],
        ])]);
        $this->getJson('/api/codigo-postal/06700')->assertStatus(502);
        $this->getJson('/api/codigo-postal/06700')->assertOk()->assertJsonPath('colonias.0', 'Roma Norte');
        Http::assertSentCount(2);
    }

    public function test_respuesta_malformada_y_fallo_de_red_se_reportan(): void
    {
        Http::fake(['postali.app/*' => Http::response('html inesperado')]);
        $this->getJson('/api/codigo-postal/06700')->assertStatus(502);
        Http::fake(['postali.app/*' => Http::failedConnection()]);
        $this->getJson('/api/codigo-postal/06700')->assertStatus(502);
    }
}
