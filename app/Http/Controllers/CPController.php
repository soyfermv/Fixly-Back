<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Http;

class CPController extends Controller
{
    public function buscar(string $cp): JsonResponse
    {
        if (strlen($cp) !== 5 || !ctype_digit($cp)) {
            return response()->json(['error' => 'Código postal inválido'], 422);
        }

    $res = Http::get("https://api.copomex.com/query/info_cp/{$cp}", [
        'token' => '51d95d9e-9760-4f38-8d25-c2a0200f0033',
    ]);

    $data = $res->json();

    if (!$res->successful() || !is_array($data)) {
        return response()->json([
            'estado' => '',
            'municipio' => '',
            'colonias' => []
        ], 500);
    }

    $registros = array_map(fn($item) => $item['response'], $data);

    if (empty($registros)) {
        return response()->json([
            'estado' => '',
            'municipio' => '',
            'colonias' => []
        ]);
    }

        return response()->json([
            'estado'    => $registros[0]['estado']    ?? '',
            'municipio' => $registros[0]['municipio'] ?? '',
            'colonias'  => array_values(array_unique(
                array_map(fn($r) => $r['asentamiento'], $registros)
            )),
        ]);
    }
}