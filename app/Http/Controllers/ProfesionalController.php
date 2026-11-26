<?php

namespace App\Http\Controllers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class ProfesionalController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $params = $request->validate(['page' => ['sometimes', 'required', 'integer', 'between:1,1000000']]);
        $clave = config('services.fixit.api_key');

        if (! is_string($clave) || trim($clave) === '') {
            return $this->responder(['message' => 'El listado de profesionales aún no está habilitado.'], 503);
        }

        try {
            $respuesta = Http::withToken($clave)->acceptJson()->connectTimeout(10)->timeout(30)
                ->withoutRedirecting()
                ->get('https://fixit-backend-1-s9g7.onrender.com/api/v1/professionals', ['page' => $params['page'] ?? 1]);
        } catch (ConnectionException) {
            return $this->responder(['message' => 'No se pudo conectar con el listado de profesionales. Intenta de nuevo.'], 502);
        }

        if (! $respuesta->successful()) {
            return $this->responder(['message' => 'El listado de profesionales no está disponible en este momento.'], 502);
        }

        $json = $respuesta->json();
        if (! is_array($json) || ! isset($json['data']) || ! is_array($json['data'])
            || ! array_is_list($json['data'])) {
            return $this->responder(['message' => 'No se pudo interpretar el listado de profesionales.'], 502);
        }

        // Publicar solamente los campos del catálogo, nunca encabezados ni errores del proveedor.
        $profesionales = [];
        foreach ($json['data'] as $profesional) {
            if (! is_array($profesional) || ! isset($profesional['id'], $profesional['name'])
                || ! is_scalar($profesional['id']) || ! is_string($profesional['name'])) {
                return $this->responder(['message' => 'No se pudo interpretar el listado de profesionales.'], 502);
            }
            $foto = $profesional['profile_photo_url'] ?? null;
            $profesionales[] = [
                'id' => $profesional['id'],
                'name' => $profesional['name'],
                'profile_photo_url' => is_string($foto) && filter_var($foto, FILTER_VALIDATE_URL)
                    && parse_url($foto, PHP_URL_SCHEME) === 'https' ? $foto : null,
                'description' => $this->texto($profesional['description'] ?? null),
                'experience_years' => is_numeric($profesional['experience_years'] ?? null)
                    ? max(0, (int) $profesional['experience_years']) : null,
                'average_rating' => is_numeric($profesional['average_rating'] ?? null)
                    ? max(0, min(5, (float) $profesional['average_rating'])) : null,
                'verified' => ($profesional['verified'] ?? false) === true,
                'city' => $this->texto($profesional['city'] ?? null),
                'state' => $this->texto($profesional['state'] ?? null),
            ];
        }

        return $this->responder([
            'data' => $profesionales,
            'meta' => [
                'current_page' => max(1, (int) ($json['current_page'] ?? ($params['page'] ?? 1))),
                'last_page' => max(1, (int) ($json['last_page'] ?? 1)),
                'per_page' => max(1, (int) ($json['per_page'] ?? 20)),
                'total' => max(0, (int) ($json['total'] ?? count($profesionales))),
            ],
        ]);
    }

    private function texto(mixed $valor): ?string
    {
        return is_string($valor) && trim($valor) !== '' ? trim($valor) : null;
    }

    private function responder(array $datos, int $estado = 200): JsonResponse
    {
        return response()->json($datos, $estado, ['Cache-Control' => 'no-store']);
    }
}
