<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class CuentaStripe extends Model {
    protected $table = 'cuentas_stripe';
    protected $guarded = ['id'];
    protected function casts(): array {
        return ['livemode' => 'boolean', 'charges_enabled' => 'boolean', 'payouts_enabled' => 'boolean', 'details_submitted' => 'boolean', 'requirements' => 'array', 'sincronizado_at' => 'datetime'];
    }
}
