<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IntentoPagoStripe extends Model
{
    protected $table = 'intentos_pago_stripe';
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'livemode' => 'boolean',
            'legacy' => 'boolean',
            'importe_centavos' => 'integer',
        ];
    }

    public function cargo()
    {
        return $this->belongsTo(Cargo::class, 'id_cargo');
    }
}
