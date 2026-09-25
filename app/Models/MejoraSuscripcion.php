<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MejoraSuscripcion extends Model
{
    protected $table = 'mejoras_suscripcion';
    protected $guarded = ['id'];
    protected $hidden = ['datos'];

    protected function casts(): array
    {
        return ['datos' => 'array', 'expira_at' => 'datetime', 'enviado_at' => 'datetime'];
    }
}
