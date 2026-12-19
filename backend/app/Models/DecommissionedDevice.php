<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DecommissionedDevice extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['device_created_at' => 'datetime', 'decommissioned_at' => 'datetime'];
}
