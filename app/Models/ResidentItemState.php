<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ResidentItemState extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['archivado' => 'boolean', 'recordar_en' => 'datetime'];
}
