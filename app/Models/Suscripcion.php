<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Suscripcion extends Model
{
    protected $table = 'suscripciones';
    protected $guarded = ['id'];
    protected function casts(): array
    {
        return ['paid_until' => 'datetime', 'renovacion_automatica' => 'boolean'];
    }
}
