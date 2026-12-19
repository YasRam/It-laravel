<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DecommissionRequest extends Model
{
    protected $fillable = [
        'device_id', 'requested_by', 'technical_condition', 'reason_for_decommissioning', 'decommissioning_date', 'status',
    ];
}
