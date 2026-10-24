<?php

namespace App\Http\Controllers;

use App\Models\{Aviso, Cargo, Pago, ResidentItemState};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ResidentItemController extends Controller
{
    public static function item($user, string $tipo, int $id)
    {
        $query = match ($tipo) {
            'aviso' => Aviso::where('id', '>', (int) $user->avisos_eliminados_hasta)
                ->where(fn ($q) => $q->whereNull('id_rol')->orWhere('id_rol', $user->id_rol)),
            'cargo' => Cargo::where('id_usuario', $user->id),
            'pago' => Pago::whereHas('cargo', fn ($q) => $q->where('id_usuario', $user->id)),
            default => abort(422),
        };
        return $query->where('id_fraccionamiento', $user->id_fraccionamiento)->findOrFail($id);
    }

    public function index(Request $request)
    {
        return ResidentItemState::where('id_usuario', $request->user()->id)->get();
    }

    public function clearNotices(Request $request)
    {
        abort_unless((int) $request->user()->id_rol === 2, 403);
        return DB::transaction(function () use ($request) {
            $user = \App\Models\Usuario::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            $lastId = Aviso::where('id_fraccionamiento', $user->id_fraccionamiento)
                ->where(fn ($q) => $q->whereNull('id_rol')->orWhere('id_rol', $user->id_rol))->max('id') ?? 0;
            $user->avisos_eliminados_hasta = max((int) $user->avisos_eliminados_hasta, $lastId);
            $user->save();
            ResidentItemState::where('id_usuario', $user->id)->where('tipo', 'aviso')
                ->where('item_id', '<=', $user->avisos_eliminados_hasta)->update([
                    'recordar_en' => null, 'reminder_token' => (string) Str::uuid(),
                ]);
            return response()->json(['message' => 'Avisos eliminados de tu cuenta.', 'eliminados_hasta' => $user->avisos_eliminados_hasta]);
        }, 3);
    }

    public function update(Request $request, string $tipo, int $id)
    {
        $data = $request->validate([
            'archivado' => 'sometimes|boolean',
            'recordar_en' => 'sometimes|nullable|date|after:now',
        ]);
        $item = self::item($request->user(), $tipo, $id);
        if (!empty($data['recordar_en'])) {
            // SQL timestamps follow the application's timezone, while browsers send UTC.
            $data['recordar_en'] = \Carbon\Carbon::parse($data['recordar_en'])->setTimezone(config('app.timezone'));
            abort_if($tipo === 'pago' || !$item->activo, 422, 'Este registro no admite recordatorios.');
            abort_if($tipo === 'cargo' && !in_array($item->estatus, ['pendiente', 'vencido']), 422, 'El cargo ya no está pendiente.');
            if ($tipo === 'aviso' && $item->fecha_expiracion) {
                abort_if(\Carbon\Carbon::parse($data['recordar_en'])->gt($item->fecha_expiracion->copy()->endOfDay()), 422, 'El recordatorio debe ser antes de que finalice el aviso.');
            }
        }
        if (($data['archivado'] ?? false) && $tipo !== 'aviso') {
            abort_unless($tipo === 'pago' && in_array($item->estatus, ['pagado', 'realizado']), 422, 'Solo puedes limpiar pagos realizados.');
        }
        if ($data['archivado'] ?? false) $data['recordar_en'] = null;
        return DB::transaction(function () use ($request, $tipo, $id, $data) {
            // Concurrent first writes are arbitrated by the existing unique constraint.
            ResidentItemState::firstOrCreate(['id_usuario' => $request->user()->id, 'tipo' => $tipo, 'item_id' => $id]);
            $state = ResidentItemState::where('id_usuario', $request->user()->id)
                ->where('tipo', $tipo)->where('item_id', $id)->lockForUpdate()->firstOrFail();
            if (array_key_exists('recordar_en', $data)) {
                // Invalidates an already queued occurrence on reschedule/cancel/archive.
                $data['reminder_token'] = (string) Str::uuid();
            }
            $state->update($data);
            return $state;
        }, 3);
    }
}
