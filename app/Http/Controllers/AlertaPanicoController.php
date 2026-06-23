<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\AlertaPanico;
use App\Models\Bitacora;
use Illuminate\Support\Facades\DB;

class AlertaPanicoController extends Controller
{
    public function index(Request $request)
    {
        $alertas = AlertaPanico::where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->with(['usuario', 'lote'])
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(fn($a) => [
                'id'               => $a->id,
                'estatus'          => $a->estatus,
                'fecha'            => $a->created_at->toISOString(),
                'nombre_residente' => $a->usuario?->nombre . ' ' . $a->usuario?->apellido_paterno,
                'lote'             => $a->lote?->numero ?? 'Sin lote',
                'manzana'          => $a->lote?->manzana ?? '',
            ]);

        return response()->json($alertas);
    }

    public function store(Request $request)
    {
        $user = $request->user();

        $loteUsuario = DB::table('lotes_usuarios')
            ->where('id_usuario', $user->id)
            ->where('activo', 1)
            ->first();

        $alerta = AlertaPanico::create([
            'id_usuario'         => $user->id,
            'id_fraccionamiento' => $user->id_fraccionamiento,
            'id_lote'            => $loteUsuario?->id_lote,
            'estatus'            => 'activa',
        ]);

        Bitacora::registrar(
            1,
            "⚠️ ALERTA DE PÁNICO — {$user->nombre} {$user->apellido_paterno} (Lote: " . ($loteUsuario?->id_lote ?? 'Sin lote') . ")",
            $user->id_fraccionamiento
        );

        return response()->json([
            'message' => 'Alerta de emergencia enviada correctamente.',
            'alerta'  => $alerta->id,
        ], 201);
    }

    public function atender(Request $request, int $id)
    {
        $alerta = AlertaPanico::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->firstOrFail();

        $alerta->update(['estatus' => 'atendida']);

        return response()->json(['message' => 'Alerta marcada como atendida.']);
    }
}