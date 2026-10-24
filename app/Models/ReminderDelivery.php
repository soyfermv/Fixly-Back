<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReminderDelivery extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'available_at' => 'datetime',
        'scheduled_at' => 'datetime',
        'finished_at' => 'datetime',
        'acknowledged_subscriptions' => 'array',
    ];

    public function state()
    {
        return $this->belongsTo(ResidentItemState::class, 'resident_item_state_id');
    }
}
