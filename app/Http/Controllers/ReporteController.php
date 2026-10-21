<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Reporte;
use App\Models\Bitacora;
use App\Models\Notificacion;
use App\Models\Usuario;
use App\Notifications\EstadoReporteNotification;
use App\Notifications\NuevoCargoNotification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class ReporteController extends Controller
{
    public function index(Request $request)
    {
        $reportes = Reporte::visiblesPara($request->user())
            ->with(['usuario', 'lote', 'seguimientos', 'tipoReporte'])
            ->orderBy('fecha_reporte', 'asc')
            ->get();

        return response()->json($reportes);
    }

    public function store(Request $request)
    {
        $esResidente = (int) $request->user()->id_rol === 2;
        if ($esResidente) {
            abort_if(($request->has('estatus') && $request->estatus !== 'abierto')
                || ($request->has('activo') && !$request->boolean('activo')), 403,
                'Solo el administrador puede gestionar el estado de los reportes.');
        }

        $request->validate([
            'titulo'          => 'required|string|max:255',
            'descripcion'     => 'required|string',
            'id_lote'         => ['nullable', Rule::exists('lotes', 'id')->where(function ($query) use ($request, $esResidente) {
                $query->where('id_fraccionamiento', $request->user()->id_fraccionamiento);
                if ($esResidente) {
                    $query->whereExists(fn ($asignacion) => $asignacion->selectRaw('1')
                        ->from('lotes_usuarios')->whereColumn('lotes_usuarios.id_lote', 'lotes.id')
                        ->where('lotes_usuarios.id_usuario', $request->user()->id)
                        ->where('lotes_usuarios.activo', true));
                }
            })],
            'id_tipo_reporte' => 'required|exists:tipo_reporte,id',
            'fecha_reporte'   => 'required|date',
            'estatus'         => 'sometimes|string|in:abierto,en_proceso,resuelto,cerrado,cancelado',
            'imagen'          => 'nullable|image|max:2048',
            'activo'          => 'sometimes|boolean',
        ]);

        $reporte = new Reporte();
        $reporte->titulo             = $request->titulo;
        $reporte->descripcion        = $request->descripcion;
        $reporte->id_lote            = $request->id_lote;
        $reporte->id_tipo_reporte    = $request->id_tipo_reporte;
        $reporte->fecha_reporte      = $request->fecha_reporte;
        $reporte->estatus            = $request->estatus ?? 'abierto';
        $reporte->activo             = $request->activo ?? true;
        $reporte->id_usuario         = $request->user()->id;
        $reporte->id_fraccionamiento = $request->user()->id_fraccionamiento;

        if ($request->hasFile('imagen')) {
            $cloudinary = new \App\Services\CloudinaryService();
            $reporte->imagen = $cloudinary->subir($request->file('imagen'), 'reportes');
        }

        return DB::transaction(function () use ($reporte, $request) {
            $reporte->save();

            // ── Notificar al residente que se registró su reporte ─────────────────
            $usuarioCreador = $request->user();

            if ($usuarioCreador->id_rol === 2) {
                // Residente crea el reporte → notificar al residente (BD + WebPush)
                Notificacion::crearDeReporte(
                    idUsuario:     $reporte->id_usuario,
                    tituloReporte: $reporte->titulo,
                    estadoNuevo:   $reporte->estatus
                );

                $usuarioCreador->notify(new EstadoReporteNotification($reporte, $reporte->estatus));

                // También notificar al admin del fraccionamiento
                $admin = Usuario::where('id_fraccionamiento', $reporte->id_fraccionamiento)
                    ->where('id_rol', 1)
                    ->first();

                if ($admin) {
                    Notificacion::crearDeReporteParaAdmin(
                        idAdmin:         $admin->id,
                        tituloReporte:   $reporte->titulo,
                        nombreResidente: $usuarioCreador->nombre . ' ' . $usuarioCreador->apellido_paterno
                    );

                    $admin->notify(new EstadoReporteNotification($reporte, "Nuevo reporte de {$usuarioCreador->nombre}"));
                }
            } else {
                // Admin crea el reporte → notificar solo al residente del lote
                $residente = Usuario::where('id_fraccionamiento', $reporte->id_fraccionamiento)
                    ->where('id_rol', 2)
                    ->whereHas('lotes', fn($q) => $q->where('lotes.id', $reporte->id_lote))
                    ->first();

                if ($residente) {
                    Notificacion::crearDeReporte(
                        idUsuario:     $residente->id,
                        tituloReporte: $reporte->titulo,
                        estadoNuevo:   $reporte->estatus
                    );

                    $residente->notify(new EstadoReporteNotification($reporte, $reporte->estatus));
                }
            }
            // ─────────────────────────────────────────────────────────────────────

            // Si ya nace resuelto → genera cargo
            if (strtolower($reporte->estatus) === 'resuelto') {
                Log::info("Generando cargo inicial - Reporte ID: " . $reporte->id);
                $this->generarCargoComision($reporte);
            }

            Bitacora::registrar(1, "Se creó un nuevo reporte: {$reporte->titulo}");

            return response()->json([
                'message' => 'Reporte creado correctamente',
                'reporte' => $reporte->load(['usuario', 'lote', 'seguimientos', 'tipoReporte']),
            ], 201);
        });
    }

    public function show(Request $request, $id)
    {
        $reporte = Reporte::visiblesPara($request->user())->where('id', $id)
            ->with(['usuario', 'lote', 'seguimientos.usuario', 'tipoReporte'])
            ->first();

        if (!$reporte) {
            return response()->json(['message' => 'Reporte no encontrado'], 404);
        }

        return response()->json($reporte);
    }

    public function update(Request $request, $id)
    {
        $reporte = Reporte::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->first();

        if (!$reporte) {
            return response()->json(['message' => 'Reporte no encontrado'], 404);
        }

        $request->validate([
            'titulo'          => 'sometimes|string|max:255',
            'descripcion'     => 'sometimes|string',
            'id_lote'         => 'nullable|exists:lotes,id',
            'id_tipo_reporte' => 'sometimes|exists:tipo_reporte,id',
            'fecha_reporte'   => 'sometimes|date',
            'estatus'         => 'sometimes|string|in:abierto,en_proceso,resuelto,cerrado,cancelado',
            'imagen'          => 'nullable|image|max:2048',
            'activo'          => 'sometimes|boolean',
        ]);

        $estatusAnterior = $reporte->estatus;

        $reporte->titulo          = $request->titulo          ?? $reporte->titulo;
        $reporte->descripcion     = $request->descripcion     ?? $reporte->descripcion;
        $reporte->id_lote         = $request->id_lote         ?? $reporte->id_lote;
        $reporte->id_tipo_reporte = $request->id_tipo_reporte ?? $reporte->id_tipo_reporte;
        $reporte->fecha_reporte   = $request->fecha_reporte   ?? $reporte->fecha_reporte;
        $reporte->estatus         = $request->estatus         ?? $reporte->estatus;
        $reporte->activo          = $request->activo          ?? $reporte->activo;

        if ($request->hasFile('imagen')) {
            $cloudinary = new \App\Services\CloudinaryService();
            if ($reporte->imagen) {
                $cloudinary->eliminar($reporte->imagen);
            }
            $reporte->imagen = $cloudinary->subir($request->file('imagen'), 'reportes');
        }

        return DB::transaction(function () use ($reporte, $estatusAnterior) {
            // Leer el estado actual bajo bloqueo antes de decidir la transición.
            $estatusAnterior = Reporte::whereKey($reporte->id)->lockForUpdate()->value('estatus');
            $reporte->save();

            // ── Notificar cambio de estatus al residente ───────────────────────
            if ($estatusAnterior !== $reporte->estatus) {
                $residente = $reporte->usuario;
                if ($residente) {
                    Notificacion::crearDeReporte(
                        idUsuario:     $residente->id,
                        tituloReporte: $reporte->titulo,
                        estadoNuevo:   $reporte->estatus
                    );

                    $residente->notify(new EstadoReporteNotification($reporte, $reporte->estatus));
                }
            }

            // Si cambia a resuelto → generar cargo
            if (strtolower($estatusAnterior) !== 'resuelto' && strtolower($reporte->estatus) === 'resuelto') {
                $this->generarCargoComision($reporte);
            }

            Bitacora::registrar(2, "Se actualizaron los datos del reporte: {$reporte->titulo}");

            return response()->json([
                'message' => 'Reporte actualizado correctamente',
                'reporte' => $reporte->load(['usuario', 'lote', 'seguimientos', 'tipoReporte']),
            ]);
        });
    }

    public function destroy(Request $request, $id)
    {
        $reporte = Reporte::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->first();

        if (!$reporte) {
            return response()->json(['message' => 'Reporte no encontrado'], 404);
        }

        Bitacora::registrar(3, "Se eliminó el reporte: {$reporte->titulo}");

        if ($reporte->imagen) {
            $cloudinary = new \App\Services\CloudinaryService();
            $cloudinary->eliminar($reporte->imagen);
        }

        $reporte->delete();

        return response()->json(['message' => 'Reporte eliminado correctamente']);
    }

    private function generarCargoComision(Reporte $reporte): void
    {
        try {
            $cargo = app(\App\Services\CargoReporteService::class)->generar($reporte);
            if (!$cargo) {
                return;
            }
            Log::info("Cargo generado exitosamente. ID Cargo: {$cargo->id} para el Reporte ID: {$reporte->id}");
            if (!$cargo->id_lote) {
                Log::warning("Cargo del reporte ID {$reporte->id} generado sin lote asociado.");
            }
            $residente = $reporte->usuario ?? Usuario::find($reporte->id_usuario);
            if ($residente) {
                Notificacion::crearDePago(
                    idUsuario: $residente->id,
                    concepto: "Comisión por reporte: {$reporte->titulo}",
                    monto: (float) $cargo->monto
                );
                $residente->notify(new NuevoCargoNotification(
                    "Comisión por Gestión de Reporte",
                    (float) $cargo->monto,
                    "Resolución de reporte: {$reporte->titulo}"
                ));
            }
        } catch (\Throwable $e) {
            Log::error("Error al generar cargo de comisión en Reporte ID {$reporte->id}: " . $e->getMessage());
            // Propagar el fallo para revertir la transacción del reporte.
            throw $e;
        }
    }

    public function reportesPorLote(Request $request, $id_lote)
    {
        $reportes = Reporte::where('id_lote', $id_lote)
            ->visiblesPara($request->user())
            ->whereHas('lote', fn ($query) => $query
                ->where('id_fraccionamiento', $request->user()->id_fraccionamiento))
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json($reportes);
    }
}
