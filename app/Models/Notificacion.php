<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Notificacion extends Model
{
    protected $table = 'notificaciones';

    protected $fillable = [
        'id_usuario',
        'tipo',
        'titulo',
        'descripcion',
        'leida',
        'estado_reporte',
        'monto_pago',
    ];

    protected $casts = [
        'leida'      => 'boolean',
        'monto_pago' => 'decimal:2',
    ];

    public function usuario()
    {
        return $this->belongsTo(User::class, 'id_usuario');
    }

    /**
     * Notificación de cambio de estado en reporte
     */
    public static function crearDeReporte(int $idUsuario, string $tituloReporte, string $estadoNuevo): self
    {
        $titulos = [
            'abierto'   => 'Reporte recibido',
            'en_proceso' => 'Reporte en proceso',
            'resuelto'   => 'Reporte resuelto ✓',
            'cerrado'    => 'Reporte cerrado',
            'cancelado'  => 'Reporte cancelado',
        ];

        $descripciones = [
            'abierto'    => 'Tu reporte fue recibido y está en espera de atención.',
            'en_proceso' => 'Tu reporte está siendo atendido por el equipo.',
            'resuelto' => 'Tu reporte fue resuelto y se generó una comisión de cobro.',
            'cerrado'    => 'Tu reporte fue cerrado.',
            'cancelado'  => 'Tu reporte fue cancelado.',
        ];

        return self::create([
            'id_usuario'     => $idUsuario,
            'tipo'           => 'reporte',
            'titulo'         => $titulos[$estadoNuevo] ?? 'Reporte actualizado',
            'descripcion'    => ($descripciones[$estadoNuevo] ?? 'Tu reporte fue actualizado.') . " ({$tituloReporte})",
            'leida'          => false,
            'estado_reporte' => $estadoNuevo,
        ]);
    }

    /**
     * Notificación de aviso de la comunidad
     */
    public static function crearDeAviso(int $idUsuario, string $tituloAviso, string $descripcionAviso): self
    {
        return self::create([
            'id_usuario'  => $idUsuario,
            'tipo'        => 'aviso',
            'titulo'      => $tituloAviso,
            'descripcion' => $descripcionAviso,
            'leida'       => false,
        ]);
    }

    /**
     * Notificación de recordatorio de pago
     */
    public static function crearDePago(int $idUsuario, string $concepto, float $monto): self
    {
        return self::create([
            'id_usuario'  => $idUsuario,
            'tipo'        => 'pago',
            'titulo'      => 'Recordatorio de pago',
            'descripcion' => "Tienes un cargo pendiente: \"{$concepto}\" por $" . number_format($monto, 2) . ".",
            'leida'       => false,
            'monto_pago'  => $monto,
        ]);
    }
    public static function crearDeReporteParaAdmin(int $idAdmin, string $tituloReporte, string $nombreResidente): self
    {
        return self::create([
            'id_usuario'     => $idAdmin,
            'tipo'           => 'reporte',
            'titulo'         => 'Nuevo reporte recibido',
            'descripcion'    => "Se registró un nuevo reporte: \"{$tituloReporte}\" por {$nombreResidente}.",
            'leida'          => false,
            'estado_reporte' => 'abierto',
        ]);
    }
    public static function crearDePagoParaAdmin(int $idAdmin, string $concepto, float $monto, string $lote, string $dueño): self
    {
        return self::create([
            'id_usuario'  => $idAdmin,
            'tipo'        => 'pago',
            'titulo'      => 'Nuevo pago recibido',
            'descripcion' => "Se registró un pago de $" . number_format($monto, 2) . " por \"{$concepto}\" del lote {$lote} perteneciente a {$dueño}.",
            'leida'       => false,
            'monto_pago'  => $monto,
        ]);
    }
}
