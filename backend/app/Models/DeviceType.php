<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DeviceType extends Model
{
    public const CATEGORIES = ['main', 'dependent', 'network', 'other'];

    protected $fillable = ['name', 'name_ar', 'name_en', 'category', 'icon', 'position'];

    public function fields(): HasMany
    {
        return $this->hasMany(DeviceTypeField::class)->orderBy('position')->orderBy('id');
    }

    public function devices(): HasMany
    {
        return $this->hasMany(Device::class);
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'name_ar' => $this->name_ar,
            'name_en' => $this->name_en,
            'category' => $this->category,
            'icon' => $this->icon,
            'position' => $this->position,
            'fields' => $this->fields->map->toApi()->values()->all(),
        ];
    }
}
