<?php

namespace App\Http\Controllers;

use App\Models\DecommissionRequest;
use App\Models\Device;
use App\Models\DeviceType;
use App\Models\Place;
use App\Support\Access;
use App\Support\TypeFields;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DeviceController extends Controller
{
    /** Devices in every location where the user may see devices (all for admins), optionally narrowed. */
    public function index(Request $request)
    {
        $allowed = Access::locationsWith($request->user(), 'devices.view');
        $query = Device::with(['type', 'place.location', 'specs'])
            ->when($allowed !== null, fn ($q) => $q->whereHas('place', fn ($p) => $p->whereIn('location_id', $allowed)))
            ->when($request->integer('location_id'), fn ($q, $lid) => $q->whereHas('place', fn ($p) => $p->where('location_id', $lid)))
            ->when($request->integer('place_id'), fn ($q, $pid) => $q->where('place_id', $pid))
            ->orderBy('id');

        return $query->get()->map->toApi();
    }

    public function show(Request $request, int $id)
    {
        return $this->findAccessible($request, $id)->toApi();
    }

    public function store(Request $request)
    {
        $f = $this->readFields($request->all());
        abort_unless($f['type'] ?? null, 400, 'Type is required');
        $type = $this->type($f['type']);
        $placeId = $this->placeId($request, $request->input('place_id'));
        $values = TypeFields::readValues($type, $request->input('fields'));

        $device = DB::transaction(function () use ($f, $type, $placeId, $values) {
            $device = Device::create([
                ...$this->columns($f),
                'device_type_id' => $type->id,
                'status' => in_array($f['status'] ?? null, Device::STATUSES, true) ? $f['status'] : 'active',
                'place_id' => $placeId,
            ]);
            TypeFields::saveValues($device->id, $values);

            return $device;
        });

        return response()->json($device->fresh()->toApi(), 201);
    }

    public function update(Request $request, int $id)
    {
        $device = $this->findAccessible($request, $id);
        $f = $this->readFields($request->all());
        $type = array_key_exists('type', $f) ? $this->type($f['type'] ?? abort(400, 'Type is required')) : $device->type;
        $placeId = $request->has('place_id') ? $this->placeId($request, $request->input('place_id')) : $device->place_id;
        // Only the extra fields sent are checked and saved; a type change re-checks required ones.
        $values = TypeFields::readValues($type, $request->input('fields'), partial: $type->id === $device->device_type_id);

        DB::transaction(function () use ($device, $f, $type, $placeId, $values) {
            $device->fill($this->columns($f));
            $device->device_type_id = $type->id;
            $device->place_id = $placeId;
            if (in_array($f['status'] ?? null, Device::STATUSES, true)) {
                $device->status = $f['status'];
            }
            $device->save();
            TypeFields::saveValues($device->id, $values);
        });

        return $device->fresh()->toApi();
    }

    public function updateStatus(Request $request, int $id)
    {
        $status = $request->input('status');
        abort_unless(in_array($status, Device::STATUSES, true), 400, 'status must be one of: '.implode(', ', Device::STATUSES));
        $device = $this->findAccessible($request, $id);
        $device->update(['status' => $status]);

        return $device->fresh()->toApi();
    }

    public function move(Request $request, int $id)
    {
        $placeId = $request->integer('place_id');
        abort_unless($placeId, 400, 'place_id is required');
        $device = $this->findAccessible($request, $id);
        $place = Place::find($placeId) ?? abort(400, 'Place not found');
        abort_unless(Access::canAccessLocation($request->user(), $place->location_id), 403, 'Cannot move device to a place outside your location');
        $device->update(['place_id' => $place->id]);

        return $device->fresh()->toApi();
    }

    public function destroy(Request $request, int $id)
    {
        $device = $this->findAccessible($request, $id);
        DB::transaction(function () use ($device) {
            DecommissionRequest::where('device_id', $device->id)->where('status', 'pending')->update(['status' => 'cancelled']);
            $device->delete();
        });

        return response()->noContent();
    }

    /** Excel import. Every row is checked first, then all are added in one transaction. */
    public function bulk(Request $request)
    {
        $rows = $request->input('devices');
        abort_unless(is_array($rows) && array_is_list($rows) && $rows, 400, 'Devices array is required');
        $max = config('management.max_bulk_devices');
        abort_if(count($rows) > $max, 400, "At most $max devices per import");

        $user = $request->user();
        $home = $user->is_admin ? null : $user->location_id;
        $defaultPlaceId = $home ? Place::where('location_id', $home)->orderBy('id')->value('id') : null;

        $prepared = [];
        foreach ($rows as $index => $raw) {
            $label = 'Row '.($index + 1);
            abort_unless(is_array($raw), 400, "$label: invalid row");
            try {
                $f = $this->readFields($raw);
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                abort(400, "$label: ".$e->getMessage());
            }
            if (empty($f['type'])) {
                continue; // rows without a type are skipped
            }
            $type = DeviceType::where('name', mb_strtolower($f['type']))->first() ?? abort(400, "$label: unknown device type");
            $placeId = null;
            if (($raw['place_id'] ?? null) !== null && $raw['place_id'] !== '') {
                $placeId = filter_var($raw['place_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: abort(400, "$label: invalid place_id");
                $place = Place::find($placeId) ?? abort(400, "$label: place not found");
                abort_unless(Access::canAccessLocation($user, $place->location_id), 403, "$label: access denied to this place");
            } elseif (! $user->is_admin) {
                $byName = ($f['location'] ?? null) && $home
                    ? Place::where('location_id', $home)->whereRaw('LOWER(name) = ?', [mb_strtolower($f['location'])])->value('id')
                    : null;
                $placeId = $byName ?: $defaultPlaceId;
                abort_unless($placeId, 400, 'No place available in your location. Create a place first.');
            }
            $prepared[] = [
                ...$this->columns($f),
                'device_type_id' => $type->id,
                'status' => in_array($f['status'] ?? null, Device::STATUSES, true) ? $f['status'] : 'active',
                'place_id' => $placeId,
            ];
        }

        $created = DB::transaction(fn () => array_map(fn ($row) => Device::create($row), $prepared));

        return response()->json([
            'created' => count($created),
            'devices' => array_map(fn (Device $d) => $d->toApi(), $created),
        ], 201);
    }

    private function findAccessible(Request $request, int $id): Device
    {
        $device = Device::find($id) ?? abort(404, 'Device not found');
        abort_unless(Access::canAccessDevice($request->user(), $device), 403, 'Access denied');

        return $device;
    }

    private function type(string $name): DeviceType
    {
        return DeviceType::with('fields')->where('name', mb_strtolower($name))->first() ?? abort(400, 'Unknown device type');
    }

    /** A place the user may put devices in. Only admins may leave a device without a place. */
    private function placeId(Request $request, mixed $value): ?int
    {
        if ($value === null || $value === '') {
            abort_unless($request->user()->is_admin, 400, 'Place is required');

            return null;
        }
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($id === false, 400, 'Invalid place');
        $place = Place::find($id) ?? abort(400, 'Invalid place');
        abort_unless(Access::canAccessLocation($request->user(), $place->location_id), 403, 'Access denied to this place');

        return $place->id;
    }

    /** The editable text fields that were sent (trimmed; empty means cleared). */
    private function readFields(array $body): array
    {
        $limits = [
            'type' => ['Type', 50], 'model' => ['Model', 200], 'serial_number' => ['Serial number', 200], 'user' => ['User', 200],
            'location' => ['Location', 200], 'purchase_date' => ['Purchase date', 50], 'notes' => ['Notes', 2000],
        ];
        $out = [];
        foreach ($limits as $key => [$label, $max]) {
            if (! array_key_exists($key, $body)) {
                continue;
            }
            $v = $body[$key] === null ? '' : trim((string) $body[$key]);
            abort_if(mb_strlen($v) > $max, 400, "$label must be at most $max characters");
            $out[$key] = $v === '' ? null : $v;
        }
        if (array_key_exists('status', $body)) {
            $out['status'] = $body['status'];
        }

        return $out;
    }

    private function columns(array $f): array
    {
        return array_intersect_key($f, array_flip(['model', 'serial_number', 'user', 'location', 'purchase_date', 'notes']));
    }
}
