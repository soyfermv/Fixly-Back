<?php

namespace App\Http\Controllers;

use App\Models\Notificacion;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class NotificacionController extends Controller
{
    /**
     * GET /api/notificaciones
     * Devuelve todas las notificaciones del residente autenticado
     */
    public function index(Request $request): JsonResponse
    {
        $notificaciones = Notificacion::where('id_usuario', $request->user()->id)
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(fn($n) => [
                'id'             => $n->id,
                'tipo'           => $n->tipo,
                'titulo'         => $n->titulo,
                'descripcion'    => $n->descripcion,
                'leida'          => $n->leida,
                'fecha'          => $n->created_at->toISOString(),
                'estadoReporte'  => $n->estado_reporte,
                'montoPago'      => $n->monto_pago,
            ]);

        return response()->json($notificaciones);
    }

    /**
     * PATCH /api/notificaciones/{id}/leer
     * Marca una notificación como leída
     */
    public function marcarLeida(Request $request, int $id): JsonResponse
    {
        $notificacion = Notificacion::where('id', $id)
            ->where('id_usuario', $request->user()->id)
            ->firstOrFail();

        $notificacion->update(['leida' => true]);

        return response()->json(['message' => 'Notificación marcada como leída']);
    }

    /**
     * PATCH /api/notificaciones/leer-todas
     * Marca todas las notificaciones del residente como leídas
     */
    public function marcarTodasLeidas(Request $request): JsonResponse
    {
        Notificacion::where('id_usuario', $request->user()->id)
            ->where('leida', false)
            ->update(['leida' => true]);

        return response()->json(['message' => 'Todas las notificaciones marcadas como leídas']);
    }
}