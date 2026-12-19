<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An extra field of a device type. A device's value is kept in device_specs under `key`. */
class DeviceTypeField extends Model
{
    public const KINDS = ['text', 'number', 'date', 'select'];

    public $timestamps = false;

    protected $fillable = ['device_type_id', 'key', 'label_ar', 'label_en', 'kind', 'options', 'required', 'position'];

    protected $casts = ['options' => 'array', 'required' => 'boolean'];

    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'key' => $this->key,
            'label_ar' => $this->label_ar,
            'label_en' => $this->label_en,
            'kind' => $this->kind,
            'options' => $this->options ?? [],
            'required' => $this->required,
        ];
    }
}
