<?php

namespace App\Http\Controllers;

use App\Models\Pago;
use App\Models\Cargo;
use App\Models\Bitacora;
use App\Models\Usuario;
use App\Notifications\PagoConfirmadoNotification;
use App\Notifications\NuevoCargoNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PagoController extends Controller
{
    public function index(Request $request)
    {
        $pagos = Pago::where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->when((int) $request->user()->id_rol === 2, fn ($query) => $query->where('id_usuario', $request->user()->id))
            ->where('activo', true)
            ->with(['usuario', 'cargo.conceptoPago', 'cargo.lote'])
            ->get();

        return response()->json($pagos);
    }

    public function store(Request $request)
    {
        $request->validate([
            'id_cargo'    => [
                'required',
                Rule::exists('cargos', 'id')->where(function ($query) use ($request) {
                    $query->where('id_fraccionamiento', $request->user()->id_fraccionamiento);
                }),
            ],
            'metodo_pago' => ['required', Rule::in(['efectivo', 'transferencia', 'tarjeta', 'Efectivo', 'Transferencia', 'Tarjeta'])],
            'referencia'  => 'nullable|string|max:255',
            'monto'       => 'required|numeric|min:0|decimal:0,2',
        ]);

        return DB::transaction(function () use ($request) {
            // lockForUpdate: evita que dos peticiones simultáneas paguen el mismo cargo a la vez
            $cargo = Cargo::where('id', $request->id_cargo)
                ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($cargo->activo && in_array($cargo->estatus, ['pendiente', 'vencido'], true), 422,
                'El cargo no está disponible para pago.');

            // Impedir pagos duplicados
            $pagoExistente = Pago::where('id_cargo', $cargo->id)
                ->where('activo', true)
                ->exists();

            if ($pagoExistente) {
                return response()->json([
                    'message' => 'Este cargo ya tiene un pago registrado.'
                ], 422);
            }

            // Evitar cobrar por otro medio mientras una tarjeta aún puede confirmarse.
            $intentoTarjeta = \App\Models\IntentoPagoStripe::where('id_cargo', $cargo->id)
                ->where('estatus', '!=', 'canceled')->exists();
            if ($intentoTarjeta || ($cargo->stripe_payment_intent_id && $cargo->stripe_payment_status !== 'canceled')) {
                return response()->json([
                    'message' => 'Hay un intento con tarjeta pendiente. Consulta su estado antes de registrar otro pago.',
                ], 422);
            }

            $montoEsperado = (int) round((float) $cargo->total_a_pagar * 100);
            $montoRecibido = (int) round((float) $request->monto * 100);

            if ($montoRecibido < $montoEsperado) {
                return response()->json([
                    'message' => 'Monto insuficiente. El total a pagar es $ '.number_format($montoEsperado / 100, 2)
                ], 422);
            }

            if ($montoRecibido > $montoEsperado) {
                return response()->json([
                    'message' => 'El monto excede el total a pagar de $ '.number_format($montoEsperado / 100, 2)
                ], 422);
            }

            $pago = new Pago();
            $pago->id_cargo            = $cargo->id;
            $pago->id_usuario          = $cargo->id_usuario;
            $pago->id_fraccionamiento  = $request->user()->id_fraccionamiento;
            $pago->monto               = $montoRecibido / 100;
            $pago->metodo_pago         = $request->metodo_pago;
            $pago->referencia          = $request->referencia;
            $pago->fecha_pago          = now();
            $pago->estatus             = 'pagado';
            $pago->activo              = true;
            $pago->save();

            $cargo->update(['estatus' => 'pagado']);

            $pago->load(['cargo.conceptoPago', 'cargo.lote']);

            $concepto = $pago->cargo->conceptoPago?->nombre ?? 'Comisión por reporte';
            $lote     = $pago->cargo->lote?->numero ?? 'N/A';
            
            $admins = Usuario::where('id_fraccionamiento', $request->user()->id_fraccionamiento)
                ->where('id_rol', 1)
                ->get();

            $dueño = Usuario::whereHas('lotes', function ($q) use ($pago) {
                $q->where('lotes.id', $pago->cargo->id_lote);
            })->first();

            $nombreDueño = $dueño
                ? "{$dueño->nombre} {$dueño->apellido_paterno}"
                : 'N/A';

            // 1. Notificar a los administradores (BD in-app + WebPush)
            foreach ($admins as $admin) {
                \App\Models\Notificacion::crearDePagoParaAdmin(
                    idAdmin: $admin->id,
                    concepto: $concepto,
                    monto: $pago->monto,
                    lote: $lote,
                    dueño: $nombreDueño
                );

                $admin->notify(new PagoConfirmadoNotification(
                    "{$concepto} (Lote {$lote})",
                    (float) $pago->monto
                ));
            }

            // 2. Notificar al residente la confirmación de su pago (WebPush)
            $residente = Usuario::find($pago->id_usuario);
            if ($residente) {
                $residente->notify(new PagoConfirmadoNotification(
                    $concepto,
                    (float) $pago->monto
                ));
            }

            Bitacora::registrar(
                1,
                "Se registró un pago de $ {$pago->monto} via {$pago->metodo_pago} para '{$concepto}' del lote {$lote} perteneciente a {$nombreDueño}"
            );

            return response()->json([
                'message' => 'Pago registrado correctamente',
                'pago' => $pago
            ], 201);
        });
    }

    public function show(Request $request, $id)
    {
        $pago = Pago::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->when((int) $request->user()->id_rol === 2, fn ($query) => $query->where('id_usuario', $request->user()->id))
            ->where('activo', true)
            ->with(['usuario', 'cargo.conceptoPago', 'cargo.lote'])
            ->firstOrFail();

        return response()->json($pago);
    }

    public function update(Request $request, $id)
    {
        return DB::transaction(function () use ($request, $id) {
        $pago = Pago::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->where('activo', true)
            ->lockForUpdate()
            ->firstOrFail();

        $pago->asegurarManual();

        $request->validate([
            'metodo_pago' => ['sometimes', Rule::in(['efectivo', 'transferencia', 'tarjeta', 'Efectivo', 'Transferencia', 'Tarjeta'])],
            'referencia'  => 'sometimes|nullable|string',
        ]);

        // Si el pago ya está confirmado, no se permite tocar el monto
        if ($pago->estatus === 'pagado' && $request->has('monto')) {
            return response()->json([
                'message' => 'No se puede modificar el monto de un pago ya confirmado.'
            ], 422);
        }

        $pago->update($request->only(['metodo_pago', 'referencia']));

        Bitacora::registrar(
            2,
            "Se actualizaron los datos del pago ID: {$pago->id}"
        );

        return response()->json([
            'message' => 'Pago actualizado correctamente',
            'pago' => $pago
        ]);
        });
    }

    public function destroy(Request $request, $id)
    {
        return DB::transaction(function () use ($request, $id) {
            // Mismo orden de bloqueo que al cobrar: cargo, después pago.
            $idCargo = Pago::whereKey($id)->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
                ->where('activo', true)->firstOrFail()->id_cargo;
            $cargo = Cargo::whereKey($idCargo)->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
                ->lockForUpdate()->firstOrFail();
            $pago = Pago::where('id', $id)
                ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
                ->where('activo', true)
                ->with(['cargo.conceptoPago', 'cargo.lote'])
                ->lockForUpdate()
                ->firstOrFail();

            $pago->asegurarManual();
            $cargo->update(['estatus' => 'pendiente']);
            $cargo->sincronizarEstatusPorVencimiento();

            $concepto = $pago->cargo->conceptoPago?->nombre ?? 'Comisión por reporte';
            $lote     = $pago->cargo->lote?->numero ?? 'N/A';

            Bitacora::registrar(
                3,
                "Se desactivó el pago de $ {$pago->monto} y se reactivó la deuda de '{$concepto}' para el lote {$lote}"
            );

            $pago->update(['activo' => false]);

            return response()->json([
                'message' => 'Pago desactivado y deuda reactivada'
            ]);
        });
    }
}
