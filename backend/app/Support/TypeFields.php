<?php

namespace App\Support;

use App\Models\DeviceSpec;
use App\Models\DeviceType;
use App\Models\DeviceTypeField;
use Illuminate\Support\Str;

/** Extra fields of device types, and devices' values for them (kept in device_specs by key). */
final class TypeFields
{
    private const MAX_FIELDS = 40;

    /**
     * Checks the field definitions sent for a type. Existing keys are kept so stored values stay attached.
     *
     * @return list<array<string, mixed>>
     */
    public static function readDefinitions(mixed $list): array
    {
        abort_unless(is_array($list) && array_is_list($list) && count($list) <= self::MAX_FIELDS, 400, 'fields must be a list of at most '.self::MAX_FIELDS);
        $seen = [];
        $out = [];
        foreach ($list as $i => $f) {
            $labelAr = mb_substr(trim((string) ($f['label_ar'] ?? '')), 0, 80);
            $labelEn = mb_substr(trim((string) ($f['label_en'] ?? '')), 0, 80);
            abort_if($labelAr === '' && $labelEn === '', 400, 'Every field needs a name');
            $kind = ($f['kind'] ?? null) ?: 'text';
            abort_unless(in_array($kind, DeviceTypeField::KINDS, true), 400, 'field type must be one of: '.implode(', ', DeviceTypeField::KINDS));
            $options = [];
            if ($kind === 'select') {
                $raw = is_array($f['options'] ?? null) ? $f['options'] : explode(',', (string) ($f['options'] ?? ''));
                $options = array_values(array_filter(array_map(fn ($o) => mb_substr(trim((string) $o), 0, 80), $raw), fn ($o) => $o !== ''));
                abort_if(! $options || count($options) > 50, 400, 'A list field needs 1 to 50 choices');
            }
            $key = trim((string) ($f['key'] ?? ''));
            if ($key === '') {
                $key = mb_substr(trim(Str::slug($labelEn, '_'), '_'), 0, 40) ?: 'field_'.($i + 1);
            }
            abort_unless(preg_match('/^[a-z0-9_]{1,40}$/', $key), 400, 'Invalid field key');
            while (isset($seen[$key])) {
                $key = $key.'_'.($i + 1);
            }
            $seen[$key] = true;
            $out[] = [
                'key' => $key, 'label_ar' => $labelAr ?: null, 'label_en' => $labelEn ?: null, 'kind' => $kind,
                'options' => $options ?: null, 'required' => (bool) ($f['required'] ?? false), 'position' => $i,
            ];
        }

        return $out;
    }

    /** Replaces a type's fields. Values of removed fields stay in device_specs as plain specs. */
    public static function saveDefinitions(DeviceType $type, array $defs): void
    {
        $type->fields()->delete();
        foreach ($defs as $d) {
            $type->fields()->create($d);
        }
        $type->unsetRelation('fields');
    }

    /**
     * Checks a device's values for its type's fields. `partial` skips required checks for fields not
     * sent (when other parts of a device are edited). Returns key => value for the fields sent.
     *
     * @return array<string, string>
     */
    public static function readValues(?DeviceType $type, mixed $values, bool $partial = false): array
    {
        abort_if($values !== null && (! is_array($values) || (array_is_list($values) && $values !== [])), 400, 'fields must be an object');
        $values ??= [];
        $out = [];
        foreach ($type?->fields ?? [] as $d) {
            $name = $d->label_en ?: ($d->label_ar ?: $d->key);
            $sent = array_key_exists($d->key, $values);
            $raw = $sent && $values[$d->key] !== null ? trim((string) $values[$d->key]) : '';
            if ($raw === '') {
                abort_if($d->required && (! $partial || $sent), 400, "$name is required");
                if ($sent) {
                    $out[$d->key] = '';
                }

                continue;
            }
            abort_if(mb_strlen($raw) > 500, 400, "$name is too long");
            abort_if($d->kind === 'number' && ! is_numeric($raw), 400, "$name must be a number");
            abort_if($d->kind === 'date' && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw), 400, "$name must be a date");
            abort_if($d->kind === 'select' && ! in_array($raw, $d->options ?? [], true), 400, "$name: choose one of the listed values");
            $out[$d->key] = $raw;
        }

        return $out;
    }

    /** Writes field values into device_specs (an empty value removes it). */
    public static function saveValues(int $deviceId, array $values): void
    {
        foreach ($values as $key => $value) {
            DeviceSpec::where('device_id', $deviceId)->where('key', $key)->delete();
            if ($value !== '') {
                DeviceSpec::create([
                    'device_id' => $deviceId, 'key' => $key, 'value' => $value,
                    'position' => DeviceSpec::where('device_id', $deviceId)->count(),
                ]);
            }
        }
    }
}
