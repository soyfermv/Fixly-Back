<?php

namespace App\Http\Middleware;

use Closure;
use DateTimeImmutable;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateReparaciones
{
    public function handle(Request $request, Closure $next): Response
    {
        $hash = config('integraciones.reparaciones.token_hash');
        $expiration = config('integraciones.reparaciones.expires_at');
        try {
            $expiresAt = is_string($expiration)
                ? DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP', $expiration)
                : false;
        } catch (\ValueError) {
            $expiresAt = false;
        }

        if (! is_string($hash) || ! preg_match('/\A[a-f0-9]{64}\z/', $hash)
            || ! $expiresAt || $expiresAt->format('Y-m-d\TH:i:sP') !== $expiration) {
            return $this->error('Integración no disponible', 503);
        }

        $token = $request->bearerToken();
        if (! is_string($token) || $token === '' || $expiresAt->getTimestamp() <= now()->getTimestamp()
            || ! hash_equals($hash, hash('sha256', $token))) {
            return $this->error('No autenticado', 401);
        }

        // Esta credencial no establece un usuario ni una sesión de Sanctum.
        // Ejecutar aquí evita que la prioridad de middleware adelante el límite a la autenticación.
        $response = app(ThrottleRequests::class)->handle($request, $next, 'reparaciones-integracion');
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    private function error(string $message, int $status): Response
    {
        return response()->json(['message' => $message], $status, ['Cache-Control' => 'no-store']);
    }
}
