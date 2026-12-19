<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeviceSpec extends Model
{
    public $timestamps = false;

    protected $fillable = ['device_id', 'key', 'value', 'position'];
}
