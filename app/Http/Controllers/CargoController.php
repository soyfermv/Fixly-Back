<?php

namespace App\Http\Controllers;

use App\Models\Cargo;
use App\Models\Bitacora;
use App\Models\ConceptoPago;
use App\Models\Usuario;
use App\Notifications\NuevoCargoNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CargoController extends Controller
{
    public function index(Request $request)
    {
        $usuario = $request->user();
        $query = Cargo::where('id_fraccionamiento', $usuario->id_fraccionamiento)
            ->with(['usuario', 'lote', 'conceptoPago', 'pagos']);

        // El residente consulta sus cargos, incluidos los que no tienen lote.
        if ($usuario->id_rol == 2) {
            $query->where('id_usuario', $usuario->id);
        }

        $cargos = $query->get()->map(function ($cargo) {
            $cargo->sincronizarEstatusPorVencimiento();
            if (is_null($cargo->pago_total)) {
                $cargo->pago_total = $cargo->monto;
            }
            return $cargo;
        });

        return response()->json($cargos);
    }

    public function store(Request $request)
    {
        $request->validate([
            'id_concepto_pago'  => ['required', Rule::exists('concepto_pago', 'id')->where('id_fraccionamiento', $request->user()->id_fraccionamiento)],
            'id_usuario'        => ['required', Rule::exists('usuarios', 'id')->where('id_fraccionamiento', $request->user()->id_fraccionamiento)],
            'id_lote'           => ['required', Rule::exists('lotes', 'id')->where('id_fraccionamiento', $request->user()->id_fraccionamiento)],
            'monto'             => 'required|numeric|min:0|decimal:0,2',
            'monto_recargo'     => 'sometimes|numeric|min:0|decimal:0,2',
            'fecha_emision'     => 'sometimes|date',
        ]);

        $conceptoPago = ConceptoPago::find($request->id_concepto_pago);
        $conceptoPago->asegurarManual();
        $this->validarDestinatario($request, (int) $request->id_usuario, (int) $request->id_lote);

        $cargo = new Cargo();
        $cargo->id_concepto_pago   = $request->id_concepto_pago;
        $cargo->id_usuario         = $request->id_usuario;
        $cargo->id_lote            = $request->id_lote;
        $cargo->monto              = $request->monto;
        $cargo->pago_total         = $request->monto;
        $cargo->monto_recargo      = $request->monto_recargo ?? ($conceptoPago?->recargo ?? 0);
        $cargo->fecha_emision      = $request->fecha_emision ?? now();
        $cargo->recalcularFechaVencimiento($conceptoPago);
        $cargo->sincronizarEstatusPorVencimiento();
        $cargo->id_fraccionamiento = $request->user()->id_fraccionamiento;
        $cargo->activo             = true;
        $cargo->origen             = 'periodico';

        $cargo->save();

        $cargo->load(['conceptoPago', 'lote']);

        $concepto = $cargo->conceptoPago?->nombre ?? 'N/A';
        $lote     = $cargo->lote?->numero ?? 'N/A';

        Bitacora::registrar(1, "Se generó un cargo de $ {$cargo->monto} por concepto de '{$concepto}' al lote {$lote}");
        
        // 1. Notificar en la base de datos (campana in-app)
        \App\Models\Notificacion::crearDePago(
            idUsuario: $cargo->id_usuario,
            concepto:  $concepto,
            monto:     (float) $cargo->monto
        );

        // 2. Notificación Push al celular del residente
        $residente = Usuario::find($cargo->id_usuario);
        if ($residente) {
            $residente->notify(new NuevoCargoNotification(
                "Nuevo Cargo Asignado",
                (float) $cargo->monto,
                $concepto
            ));
        }

        return response()->json(['message' => 'Cargo generado correctamente', 'cargo' => $cargo], 201);
    }

    public function show(Request $request, $id)
    {
        $cargo = Cargo::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->when((int) $request->user()->id_rol === 2, fn ($query) => $query->where('id_usuario', $request->user()->id))
            ->with(['usuario', 'lote', 'conceptoPago', 'pagos'])
            ->firstOrFail();

        $cargo->sincronizarEstatusPorVencimiento();
        
        if (is_null($cargo->pago_total)) {
            $cargo->pago_total = $cargo->monto;
        }

        return response()->json($cargo);
    }

    public function update(Request $request, $id)
    {
        return DB::transaction(function () use ($request, $id) {
        $cargo = Cargo::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->lockForUpdate()
            ->firstOrFail();

        $cargo->asegurarEditable();

        $request->validate([
            'id_concepto_pago'  => ['sometimes', 'nullable', Rule::exists('concepto_pago', 'id')->where('id_fraccionamiento', $request->user()->id_fraccionamiento)],
            'id_usuario'        => ['sometimes', Rule::exists('usuarios', 'id')->where('id_fraccionamiento', $request->user()->id_fraccionamiento)],
            'id_lote'           => ['sometimes', 'nullable', Rule::exists('lotes', 'id')->where('id_fraccionamiento', $request->user()->id_fraccionamiento)],
            'monto'             => 'sometimes|numeric|min:0|decimal:0,2',
            'pago_total'        => 'sometimes|numeric|min:0|decimal:0,2',
            'monto_recargo'     => 'sometimes|numeric|min:0|decimal:0,2',
            'activo'            => 'sometimes|boolean',
            'fecha_emision'     => 'sometimes|date',
        ]);

        $data = $request->only([
            'id_concepto_pago',
            'id_usuario',
            'id_lote',
            'monto',
            'pago_total',
            'monto_recargo',
            'fecha_emision',
            'activo',
        ]);

        if (isset($data['id_concepto_pago']) && $data['id_concepto_pago'] == 0) {
            unset($data['id_concepto_pago']);
        }

        $data = array_filter($data, function ($value) {
            return $value !== '' && $value !== null;
        });
        $usuarioDestino = (int) ($data['id_usuario'] ?? $cargo->id_usuario);
        $loteDestino = (int) ($data['id_lote'] ?? $cargo->id_lote);
        if ($usuarioDestino !== (int) $cargo->id_usuario || $loteDestino !== (int) $cargo->id_lote) {
            $this->validarDestinatario($request, $usuarioDestino, $loteDestino);
        }

        if (isset($data['id_concepto_pago'])) {
            $nuevoConcepto = ConceptoPago::find($data['id_concepto_pago']);
            $nuevoConcepto->asegurarManual();
            $data['monto_recargo'] = $nuevoConcepto?->recargo ?? 0;
            $cargo->id_concepto_pago = $data['id_concepto_pago'];
            $cargo->fecha_emision = $data['fecha_emision'] ?? $cargo->fecha_emision;
            $cargo->recalcularFechaVencimiento($nuevoConcepto);
            $data['fecha_vencimiento'] = $cargo->fecha_vencimiento;
        } elseif (isset($data['fecha_emision']) && $cargo->conceptoPago) {
            $cargo->fecha_emision = $data['fecha_emision'];
            $cargo->recalcularFechaVencimiento();
            $data['fecha_vencimiento'] = $cargo->fecha_vencimiento;
        }

        if (isset($data['monto']) && !isset($data['pago_total']) && $cargo->estatus === 'pendiente') {
            $data['pago_total'] = $data['monto'];
        }

        $cargo->update($data);
        if ($cargo->activo && $cargo->estatus === 'cancelado' && array_key_exists('activo', $data)) {
            $cargo->update(['estatus' => 'pendiente']);
        }

        $cargo->refresh();
        $cargo->load('conceptoPago');
        $cargo->sincronizarEstatusPorVencimiento();

        $cargo->load(['conceptoPago', 'lote']);

        $concepto = $cargo->conceptoPago?->nombre ?? 'N/A';
        $lote     = $cargo->lote?->numero ?? 'N/A';

        Bitacora::registrar(
            2,
            "Se actualizaron los datos del cargo por '{$concepto}' ($ {$cargo->monto}) del lote {$lote}"
        );

        return response()->json([
            'message' => 'Cargo actualizado con éxito',
            'cargo' => $cargo
        ]);
        });
    }

    private function validarDestinatario(Request $request, int $usuario, int $lote): void
    {
        $valido = Usuario::whereKey($usuario)->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->where('activo', true)->where('id_rol', 2)
            ->whereHas('lotes', fn ($query) => $query->whereKey($lote)->where('lotes.activo', true)
                ->where('lotes.id_fraccionamiento', $request->user()->id_fraccionamiento)->where('lotes_usuarios.activo', true))->exists();
        if (!$valido) throw \Illuminate\Validation\ValidationException::withMessages([
            'id_usuario' => 'Selecciona un residente activo asignado a ese lote del mismo fraccionamiento.',
        ]);
    }

    public function destroy(Request $request, $id)
    {
        return DB::transaction(function () use ($request, $id) {
        $cargo = Cargo::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->with(['conceptoPago', 'lote'])
            ->lockForUpdate()
            ->firstOrFail();

        $cargo->asegurarEditable();

        $concepto = $cargo->conceptoPago?->nombre ?? 'N/A';
        $lote     = $cargo->lote?->numero ?? 'N/A';

        Bitacora::registrar(3, "Se eliminó el cargo de '{$concepto}' por $ {$cargo->monto} del lote {$lote}");

        $cargo->update(['activo' => false, 'estatus' => 'cancelado']);

        return response()->json(['message' => 'Cargo eliminado correctamente']);
        });
    }
}
