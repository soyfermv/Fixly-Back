<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\Response;

class CPController extends Controller
{
    public function buscar(string $cp): JsonResponse
    {
        if (strlen($cp) !== 5 || !ctype_digit($cp)) {
            return response()->json([
                'estado' => '',
                'municipio' => '',
                'colonias' => []
            ], 200);
        }

        try {
            /** @var Response $res */
            $res = Http::withoutVerifying()->get(
                "https://api.copomex.com/query/info_cp/{$cp}",
                [
                    'token' => config('services.copomex.token'),
                ]
            );

            $data = json_decode($res->body(), true);

            if (!$data || !is_array($data)) {
                return response()->json([
                    'estado' => '',
                    'municipio' => '',
                    'colonias' => []
                ], 200);
            }

            if (isset($data['error']) && $data['error'] === true) {
                return response()->json([
                    'estado' => '',
                    'municipio' => '',
                    'colonias' => []
                ], 200);
            }

            $registros = [];

            foreach ($data as $item) {
                if (isset($item['response']) && is_array($item['response'])) {
                    $registros[] = $item['response'];
                }
            }

            if (empty($registros)) {
                return response()->json([
                    'estado' => '',
                    'municipio' => '',
                    'colonias' => []
                ], 200);
            }

            return response()->json([
                'estado'    => $registros[0]['estado'] ?? '',
                'municipio' => $registros[0]['municipio'] ?? '',
                'colonias'  => array_values(array_unique(
                    array_filter(
                        array_map(fn($r) => $r['asentamiento'] ?? null, $registros)
                    )
                )),
            ], 200);

        } catch (\Throwable $e) {
            return response()->json([
                'estado' => '',
                'municipio' => '',
                'colonias' => []
            ], 200);
        }
    }
}