<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CheckoutSuscripcion extends Model
{
    protected $table = 'checkouts_suscripcion';
    protected $guarded = ['id'];
    protected $hidden = ['parametros', 'clave'];
    protected function casts(): array
    {
        return ['parametros' => 'array', 'expira_at' => 'datetime'];
    }
}
