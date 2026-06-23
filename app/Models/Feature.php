<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Feature extends Model
{
    protected $table = 'features';

    protected $fillable = [
        'key',
        'type',
        'label',
        'description'
    ];

    public function planFeatures()
    {
        return $this->hasMany(PlanFeature::class, 'id_feature');
    }
}