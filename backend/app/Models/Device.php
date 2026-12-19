<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Device extends Model
{
    public const STATUSES = ['active', 'inactive', 'maintenance'];

    protected $fillable = [
        'device_type_id', 'label', 'model', 'serial_number', 'user', 'status', 'location', 'purchase_date', 'notes',
        'technical_condition', 'reason_for_decommissioning', 'decommissioning_date', 'place_id',
    ];

    protected $casts = ['place_id' => 'integer', 'device_type_id' => 'integer'];

    public function type(): BelongsTo
    {
        return $this->belongsTo(DeviceType::class, 'device_type_id');
    }

    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class);
    }

    public function specs(): HasMany
    {
        return $this->hasMany(DeviceSpec::class)->orderBy('position')->orderBy('id');
    }

    /** Location of the device, from its place. */
    public function locationId(): ?int
    {
        return $this->place_id ? Place::whereKey($this->place_id)->value('location_id') : null;
    }

    /** Same shape as before: type name, place and location names, and specs as { key: value }. */
    public function toApi(): array
    {
        $this->loadMissing(['type', 'place.location', 'specs']);

        return [
            'id' => $this->id,
            'type' => $this->type?->name,
            'label' => $this->label,
            'model' => $this->model,
            'serial_number' => $this->serial_number,
            'user' => $this->user,
            'status' => $this->status,
            'location' => $this->location,
            'purchase_date' => $this->purchase_date,
            'notes' => $this->notes,
            'place_id' => $this->place_id,
            'technical_condition' => $this->technical_condition,
            'reason_for_decommissioning' => $this->reason_for_decommissioning,
            'decommissioning_date' => $this->decommissioning_date,
            'created_at' => $this->created_at,
            'place_name' => $this->place?->name,
            'location_id' => $this->place?->location_id,
            'location_name' => $this->place?->location?->name,
            'specs' => (object) $this->specs->pluck('value', 'key')->all(),
        ];
    }
}
