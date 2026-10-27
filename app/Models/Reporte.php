<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;

class Reporte extends Model
{
    protected $fillable = [
        'id_usuario',
        'id_fraccionamiento',
        'id_lote',
        'id_tipo_reporte',
        'titulo',
        'descripcion',
        'fecha_reporte',
        'imagen',
        'estatus',
        'activo',
        'categoria', 'ubicacion', 'servicio_solicitado', 'horario_preferido',
    ];

    protected $appends = ['imagen_url'];

    public function scopeVisiblesPara(Builder $query, Usuario $usuario): void
    {
        $query->where('id_fraccionamiento', $usuario->id_fraccionamiento);

        // El residente consulta sus reportes generales y los de sus lotes con asignación activa.
        if ((int) $usuario->id_rol === 2) {
            $query->whereNotExists(fn ($ocultos) => $ocultos->selectRaw('1')->from('reportes_ocultos')
                ->whereColumn('reportes_ocultos.id_reporte', 'reportes.id')->where('reportes_ocultos.id_usuario', $usuario->id));
            $query->where(function (Builder $visibles) use ($usuario) {
                $visibles->where('id_usuario', $usuario->id)
                    ->orWhere(fn (Builder $compartidos) => $compartidos
                        ->where(fn (Builder $categoria) => $categoria->whereNull('categoria')->orWhere('categoria', '!=', 'domicilio'))
                        ->whereHas('lote', fn (Builder $lote) => $lote
                        ->where('id_fraccionamiento', $usuario->id_fraccionamiento)
                        ->whereHas('usuarios', fn (Builder $usuarios) => $usuarios
                            ->whereKey($usuario->id)->where('lotes_usuarios.activo', true))));
            });
        }
    }

    protected function casts(): array
    {
        return [
            'fecha_reporte' => 'date',
            'activo'        => 'boolean',
            'presupuesto_monto' => 'decimal:2',
            'comision_importe' => 'decimal:2',
            'comision_aceptada_at' => 'datetime',
            'presupuesto_version' => 'integer',
            'presupuesto_respondido_at' => 'datetime',
        ];
    }

    public function getImagenUrlAttribute()
    {
        return $this->imagen
            ? asset('storage/' . $this->imagen)
            : null;
    }

    public function usuario()
    {
        return $this->belongsTo(Usuario::class, 'id_usuario');
    }

    public function lote()
    {
        return $this->belongsTo(Lote::class, 'id_lote');
    }

    public function tipoReporte()
    {
        return $this->belongsTo(TipoReporte::class, 'id_tipo_reporte');
    }

    public function seguimientos()
    {
        return $this->hasMany(SeguimientoReporte::class, 'id_reporte')
            ->orderBy('created_at', 'asc');
    }

    public function cargo()
    {
        return $this->hasOne(Cargo::class, 'id_reporte');
    }
}
