<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\ConnectionException;

class CPController extends Controller
{
    public function buscar(string $cp): JsonResponse
    {
        $vacio = ['estado' => '', 'municipio' => '', 'colonias' => []];
        if (strlen($cp) !== 5 || !ctype_digit($cp)) {
            return response()->json($vacio, 200);
        }
        $key = 'postali:mx:v1:' . $cp;
        if (($cached = Cache::get($key)) !== null) {
            return response()->json($cached);
        }
        try {
            $res = Http::acceptJson()->connectTimeout(5)->timeout(10)
                ->get('https://postali.app/api/v1/mx/cp/' . $cp);
        } catch (ConnectionException $exception) {
            return response()->json(['message' => 'No se pudo consultar el código postal. Intenta nuevamente.'], 502);
        }
        if ($res->status() === 404) {
            return response()->json($vacio);
        }
        $data = $res->json();
        if (!$res->successful() || !is_array($data)
            || ($data['cp'] ?? null) !== $cp
            || !is_string($data['estado'] ?? null) || trim($data['estado']) === ''
            || !is_string($data['municipio'] ?? null) || trim($data['municipio']) === ''
            || !is_array($data['asentamientos'] ?? null)) {
            return response()->json(['message' => 'El servicio de códigos postales no está disponible. Intenta nuevamente.'], 502);
        }
        $colonias = [];
        foreach ($data['asentamientos'] as $asentamiento) {
            $nombre = is_array($asentamiento) ? ($asentamiento['nombre'] ?? null) : null;
            if (is_string($nombre) && trim($nombre) !== '') {
                $colonias[] = trim($nombre);
            }
        }
        $resultado = [
            'estado' => $data['estado'],
            'municipio' => $data['municipio'],
            'colonias' => array_values(array_unique($colonias)),
        ];
        // Solo se almacenan consultas válidas; los fallos se pueden reintentar.
        if ($resultado['colonias']) {
            Cache::put($key, $resultado, now()->addDay());
        }
        return response()->json($resultado);
    }
}
