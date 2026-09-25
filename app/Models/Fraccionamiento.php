<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Fraccionamiento extends Model
{
    protected $table = 'fraccionamientos';
    protected $hidden = ['stripe_billing_customer_id'];

    protected $fillable = [
        'nombre',
        'imagen',     
        'id_plan',
        'plan_expires_at',
        'codigo_postal',
        'estado',
        'municipio',
        'colonia',
        'calle',
        'num_exterior',
        'telefono_contacto',
        'email_contacto',
        'telefono_emergencia',
        'activo',
        'plano_imagen',
    ];

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
            'plan_expires_at' => 'datetime',
        ];
    }

    public function plan()
    {
        return $this->belongsTo(Plan::class, 'id_plan');
    }

    public function usuarios()
    {
        return $this->hasMany(Usuario::class, 'id_fraccionamiento');
    }

    public function lotes()
    {
        return $this->hasMany(Lote::class, 'id_fraccionamiento');
    }

    public function conceptosPago()
    {
        return $this->hasMany(ConceptoPago::class, 'id_fraccionamiento');
    }

    public function reportes()
    {
        return $this->hasMany(Reporte::class, 'id_fraccionamiento');
    }

    public function avisos()
    {
        return $this->hasMany(Aviso::class, 'id_fraccionamiento');
    }

    public function bitacoras()
    {
        return $this->hasMany(Bitacora::class, 'id_fraccionamiento');
    }
}
