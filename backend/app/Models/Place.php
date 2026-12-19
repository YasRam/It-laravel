<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Place extends Model
{
    protected $fillable = ['location_id', 'name'];

    protected $casts = ['location_id' => 'integer'];

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function devices(): HasMany
    {
        return $this->hasMany(Device::class);
    }
}
