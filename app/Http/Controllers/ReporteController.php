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
            ->withExists('cargo as tiene_cargo')
            ->orderBy('fecha_reporte', 'asc')
            ->get();

        // Los reportes previos sin lote muestran la asignación actual solo si es única.
        $sinLote = $reportes->where('categoria', 'fraccionamiento')->whereNull('id_lote');
        if ($sinLote->isNotEmpty()) {
            $asignaciones = DB::table('lotes_usuarios')->join('lotes', 'lotes.id', '=', 'lotes_usuarios.id_lote')
                ->whereIn('lotes_usuarios.id_usuario', $sinLote->pluck('id_usuario'))
                ->where('lotes_usuarios.activo', true)->where('lotes.activo', true)
                ->where('lotes.id_fraccionamiento', $request->user()->id_fraccionamiento)
                ->select('lotes.id', 'lotes.numero', 'lotes.manzana', 'lotes_usuarios.id_usuario')
                ->distinct()->get()->groupBy('id_usuario');
            foreach ($sinLote as $reporte) {
                $lotes = $asignaciones->get($reporte->id_usuario, collect());
                $reporte->setAttribute('lote_reportante', $lotes->count() === 1 ? $lotes->first() : null);
            }
        }

        return response()->json($reportes);
    }

    public function misDomicilios(Request $request)
    {
        abort_unless((int) $request->user()->id_rol === 2, 403);
        return \App\Models\Lote::where('id_fraccionamiento', $request->user()->id_fraccionamiento)->where('activo', true)
            ->whereHas('usuarios', fn ($q) => $q->where('usuarios.id', $request->user()->id)->where('lotes_usuarios.activo', true))
            ->orderBy('numero')->get(['id', 'numero', 'manzana']);
    }

    public function store(Request $request)
    {
        $esResidente = (int) $request->user()->id_rol === 2;
        $categoria = $request->input('categoria') ?? 'fraccionamiento';
        if ($categoria === 'fraccionamiento' && !$request->filled('titulo') && $request->filled('id_tipo_reporte')) {
            $request->merge(['titulo' => \App\Models\TipoReporte::disponiblesPara($request->user()->id_fraccionamiento)->whereKey($request->id_tipo_reporte)->where('activo', true)->value('nombre')]);
        }
        abort_if($categoria === 'domicilio' && !$esResidente, 403, 'La ayuda a domicilio debe solicitarla el residente que acepta la comisión.');
        abort_if($request->hasAny(['presupuesto_monto', 'presupuesto_estado', 'presupuesto_version', 'presupuesto_respondido_at', 'responsable_nombre', 'comision_importe', 'comision_aceptada_at']), 403,
            'El importe y la aceptación de la comisión los registra el servidor.');
        if ($esResidente) {
            abort_if(($request->has('estatus') && $request->estatus !== 'abierto')
                || ($request->has('activo') && !$request->boolean('activo')), 403,
                'Solo el administrador puede gestionar el estado de los reportes.');
        }

        $request->validate([
            'categoria' => 'sometimes|in:fraccionamiento,domicilio',
            'acepta_comision' => $categoria === 'domicilio' ? 'required|accepted' : 'prohibited',
            'comision_confirmada' => $categoria === 'domicilio' ? 'required|numeric|min:0|max:9999999999.99|decimal:0,2' : 'prohibited',
            'ubicacion' => 'nullable|string|max:300',
            'servicio_solicitado' => 'nullable|string|max:100',
            'horario_preferido' => 'nullable|string|max:300',
            'titulo'          => 'required|string|max:255',
            'descripcion'     => 'required|string',
            'id_lote'         => ['required_if:categoria,domicilio', 'nullable', Rule::exists('lotes', 'id')->where(function ($query) use ($request, $esResidente) {
                $query->where('id_fraccionamiento', $request->user()->id_fraccionamiento);
                if ($request->input('categoria') === 'domicilio') $query->where('activo', true);
                if ($esResidente) {
                    $query->whereExists(fn ($asignacion) => $asignacion->selectRaw('1')
                        ->from('lotes_usuarios')->whereColumn('lotes_usuarios.id_lote', 'lotes.id')
                        ->where('lotes_usuarios.id_usuario', $request->user()->id)
                        ->where('lotes_usuarios.activo', true));
                }
            })],
            'id_tipo_reporte' => [$request->filled('categoria') ? 'required' : 'nullable', Rule::exists('tipo_reporte', 'id')
                ->where(fn ($q) => $q->whereNull('id_fraccionamiento')->orWhere('id_fraccionamiento', $request->user()->id_fraccionamiento))
                ->when($request->filled('categoria'), fn ($rule) => $rule->where('activo', true))],
            'fecha_reporte'   => 'required|date',
            'estatus'         => 'sometimes|string|in:abierto,en_proceso,resuelto,cerrado,cancelado',
            'imagen'          => 'nullable|image|max:2048',
            'activo'          => 'sometimes|boolean',
        ]);

        $reporte = new Reporte();
        $reporte->titulo             = $request->titulo;
        $reporte->descripcion        = $request->descripcion;
        $reporte->id_lote            = $request->id_lote;
        if ($esResidente && $categoria === 'fraccionamiento' && !$reporte->id_lote) {
            $lotes = \App\Models\Lote::where('id_fraccionamiento', $request->user()->id_fraccionamiento)
                ->where('activo', true)
                ->whereHas('usuarios', fn ($query) => $query->where('usuarios.id', $request->user()->id)
                    ->where('lotes_usuarios.activo', true))->limit(2)->pluck('id');
            if ($lotes->count() > 1) {
                throw \Illuminate\Validation\ValidationException::withMessages(['id_lote' => 'Selecciona el lote desde el que reportas.']);
            }
            $reporte->id_lote = $lotes->first();
        }
        $reporte->id_tipo_reporte    = $request->id_tipo_reporte;
        $reporte->fecha_reporte      = $request->fecha_reporte;
        $reporte->estatus            = $request->estatus ?? 'abierto';
        $reporte->activo             = $request->activo ?? true;
        $reporte->categoria          = $categoria;
        $reporte->ubicacion          = $request->ubicacion;
        $reporte->servicio_solicitado = $categoria === 'domicilio'
            ? \Illuminate\Support\Str::limit((string) \App\Models\TipoReporte::whereKey($request->id_tipo_reporte)->value('nombre'), 100, '') : null;
        $reporte->horario_preferido   = $categoria === 'domicilio' ? $request->horario_preferido : null;
        $reporte->id_usuario         = $request->user()->id;
        $reporte->id_fraccionamiento = $request->user()->id_fraccionamiento;

        if ($request->hasFile('imagen')) {
            $cloudinary = new \App\Services\CloudinaryService();
            $reporte->imagen = $cloudinary->subir($request->file('imagen'), 'reportes');
        }

        return DB::transaction(function () use ($reporte, $request) {
            if ($reporte->categoria === 'domicilio') {
                $tipo = \App\Models\TipoReporte::disponiblesPara($request->user()->id_fraccionamiento)->where('activo', true)->lockForUpdate()->findOrFail($reporte->id_tipo_reporte);
                $importe = number_format((float) $tipo->comision, 2, '.', '');
                if ($importe !== number_format((float) $request->comision_confirmada, 2, '.', '')) {
                    return response()->json(['message' => 'La comisión cambió. Revisa el importe actualizado y confirma nuevamente.', 'comision_actual' => $importe], 409);
                }
                $reporte->comision_importe = $importe;
                $reporte->comision_aceptada_at = now();
            }
            $reporte->save();

            // ── Notificar al residente que se registró su reporte ─────────────────
            $usuarioCreador = $request->user();

            if ($usuarioCreador->id_rol === 2) {
                // Residente crea el reporte → notificar al residente (BD + WebPush)
                Notificacion::crearDeReporte(
                    idUsuario:     $reporte->id_usuario,
                    tituloReporte: $reporte->titulo,
                    estadoNuevo:   $reporte->estatus,
                    reporte: $reporte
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
                        nombreResidente: $usuarioCreador->nombre . ' ' . $usuarioCreador->apellido_paterno,
                        reporte: $reporte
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
                        estadoNuevo:   $reporte->estatus,
                    reporte: $reporte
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
            ->withExists('cargo as tiene_cargo')
            ->first();

        if (!$reporte) {
            return response()->json(['message' => 'Reporte no encontrado'], 404);
        }

        return response()->json($reporte);
    }

    public function update(Request $request, $id)
    {
        abort_if($request->hasAny(['presupuesto_monto', 'presupuesto_estado', 'presupuesto_version', 'presupuesto_respondido_at', 'responsable_nombre', 'comision_importe', 'comision_aceptada_at']), 422,
            'La comisión aceptada no puede modificarse desde el seguimiento.');
        $reporte = Reporte::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->first();

        if (!$reporte) {
            return response()->json(['message' => 'Reporte no encontrado'], 404);
        }

        abort_if($request->has('categoria') && $request->categoria !== $reporte->categoria, 422, 'La categoría de una solicitud no puede cambiarse.');
        if ($reporte->categoria === 'domicilio') {
            foreach (['titulo', 'descripcion', 'id_lote', 'id_tipo_reporte', 'ubicacion', 'servicio_solicitado', 'horario_preferido'] as $campo) {
                abort_if($request->has($campo) && (string) $request->input($campo) !== (string) $reporte->$campo, 422,
                    'Los datos de la solicitud a domicilio se conservan para respetar la comisión aceptada. Usa el seguimiento para agregar información.');
            }
        }

        $request->validate([
            'titulo'          => 'sometimes|string|max:255',
            'ubicacion' => 'sometimes|nullable|string|max:300',
            'descripcion'     => 'sometimes|string',
            'id_lote' => ['nullable', Rule::exists('lotes', 'id')->where('id_fraccionamiento', $request->user()->id_fraccionamiento)],
            'id_tipo_reporte' => ['sometimes', 'nullable', Rule::exists('tipo_reporte', 'id')
                ->where(fn ($q) => $q->whereNull('id_fraccionamiento')->orWhere('id_fraccionamiento', $request->user()->id_fraccionamiento))],
            'fecha_reporte'   => 'sometimes|date',
            'estatus'         => 'sometimes|string|in:abierto,en_proceso,resuelto,cerrado,cancelado',
            'imagen'          => 'nullable|image|max:2048',
            'activo'          => 'sometimes|boolean',
        ]);

        $estatusAnterior = $reporte->estatus;

        $reporte->titulo          = $request->titulo          ?? $reporte->titulo;
        $reporte->descripcion     = $request->descripcion     ?? $reporte->descripcion;
        $reporte->ubicacion       = $request->ubicacion       ?? $reporte->ubicacion;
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
            $actual = Reporte::whereKey($reporte->id)->lockForUpdate()->firstOrFail();
            $estatusAnterior = $actual->estatus;
            $reporte->save();

            // ── Notificar cambio de estatus al residente ───────────────────────
            if ($estatusAnterior !== $reporte->estatus) {
                $residente = $reporte->usuario;
                if ($residente) {
                    Notificacion::crearDeReporte(
                        idUsuario:     $residente->id,
                        tituloReporte: $reporte->titulo,
                        estadoNuevo:   $reporte->estatus,
                    reporte: $reporte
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

    public function ocultar(Request $request, int $id)
    {
        abort_unless((int) $request->user()->id_rol === 2, 403);
        $reporte = Reporte::visiblesPara($request->user())->findOrFail($id);
        DB::table('reportes_ocultos')->insertOrIgnore([
            'id_usuario' => $request->user()->id, 'id_reporte' => $reporte->id, 'created_at' => now(),
        ]);
        return response()->json(['message' => 'Reporte eliminado de tu lista.']);
    }

    public function destroy(Request $request, $id)
    {
        return DB::transaction(function () use ($request, $id) {
        $reporte = Reporte::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->lockForUpdate()->first();

        if (!$reporte) {
            return response()->json(['message' => 'Reporte no encontrado'], 404);
        }

        abort_if($reporte->comision_aceptada_at || \App\Models\Cargo::where('id_reporte', $reporte->id)->exists(), 409,
            'Este reporte tiene una comisión aceptada o historial financiero. Debe conservarse; puedes cerrarlo desde el seguimiento.');

        Bitacora::registrar(3, "Se eliminó el reporte: {$reporte->titulo}");

        if ($reporte->imagen) {
            $cloudinary = new \App\Services\CloudinaryService();
            $cloudinary->eliminar($reporte->imagen);
        }

        $reporte->delete();

        return response()->json(['message' => 'Reporte eliminado correctamente']);
        });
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
                    concepto: ($reporte->categoria === 'domicilio' ? 'Comisión por ayuda a domicilio: ' : 'Comisión por reporte: ').$reporte->titulo,
                    monto: (float) $cargo->monto
                );
                $residente->notify(new NuevoCargoNotification(
                    $reporte->categoria === 'domicilio' ? 'Comisión por ayuda a domicilio' : 'Comisión por Gestión de Reporte',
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
