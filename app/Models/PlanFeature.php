<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlanFeature extends Model
{
    protected $table = 'plan_features';

    protected $fillable = [
        'id_plan',
        'id_feature',
        'value'
    ];

    public function plan()
    {
        return $this->belongsTo(Plan::class, 'id_plan');
    }

    public function feature()
    {
        return $this->belongsTo(Feature::class, 'id_feature');
    }
}