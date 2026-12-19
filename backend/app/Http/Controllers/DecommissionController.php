<?php

namespace App\Http\Controllers;

use App\Models\DecommissionedDevice;
use App\Models\DecommissionRequest;
use App\Models\Device;
use App\Support\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DecommissionController extends Controller
{
    /** Anyone who may make requests in the device's location may ask for it to be decommissioned. */
    public function request(Request $request)
    {
        $deviceId = $request->integer('device_id');
        abort_unless($deviceId, 400, 'Device ID is required');
        $device = Device::find($deviceId) ?? abort(404, 'Device not found');
        abort_unless(Access::canAccessDevice($request->user(), $device), 403, 'Access denied');
        abort_if(DecommissionRequest::where('device_id', $deviceId)->where('status', 'pending')->exists(), 400, 'Decommission request already pending for this device');

        $row = DecommissionRequest::create([
            'device_id' => $deviceId,
            'requested_by' => $request->user()->id,
            ...$this->info($request),
            'status' => 'pending',
        ]);

        return response()->json($row->fresh(), 201);
    }

    /** Decommission without a request: needs approving requests and deleting devices in its location. */
    public function decommissionNow(Request $request, int $id)
    {
        $device = Device::find($id) ?? abort(404, 'Device not found');
        $lid = $device->locationId();
        $user = $request->user();
        abort_unless(Access::can($user, 'requests.approve', $lid) && Access::can($user, 'devices.delete', $lid), 403, 'Insufficient permissions');

        return self::decommission($device, $this->info($request));
    }

    /** Decommissioned devices of every location where the user may see devices (all for admins). */
    public function decommissioned(Request $request)
    {
        $allowed = Access::locationsWith($request->user(), 'devices.view');

        return DecommissionedDevice::query()
            ->leftJoin('locations as l', 'l.id', '=', 'decommissioned_devices.location_id')
            ->when($allowed !== null, fn ($q) => $q->whereIn('decommissioned_devices.location_id', $allowed))
            ->when($request->integer('location_id'), fn ($q, $lid) => $q->where('decommissioned_devices.location_id', $lid))
            ->orderByDesc('decommissioned_at')
            ->get(['decommissioned_devices.*', 'l.name as location_name']);
    }

    /**
     * Moves a device to the archive and removes it, all or nothing. Pending requests for it are closed
     * (the one being approved, if any, becomes "approved").
     */
    public static function decommission(Device $device, array $info, ?int $approvedRequestId = null): DecommissionedDevice
    {
        return DB::transaction(function () use ($device, $info, $approvedRequestId) {
            $archived = DecommissionedDevice::create([
                'original_device_id' => $device->id,
                'location_id' => $device->locationId(),
                'type' => $device->type->name,
                'model' => $device->model,
                'serial_number' => $device->serial_number,
                'user' => $device->user,
                'status' => 'decommissioned',
                'location' => $device->location,
                'purchase_date' => $device->purchase_date,
                'notes' => $device->notes,
                'technical_condition' => $info['technical_condition'] ?? null,
                'reason_for_decommissioning' => $info['reason_for_decommissioning'] ?? null,
                'decommissioning_date' => $info['decommissioning_date'] ?? null,
                'device_created_at' => $device->created_at,
            ]);
            if ($approvedRequestId) {
                DecommissionRequest::whereKey($approvedRequestId)->update(['status' => 'approved']);
            }
            DecommissionRequest::where('device_id', $device->id)->where('status', 'pending')->update(['status' => 'cancelled']);
            $device->delete();

            return $archived->fresh();
        });
    }

    private function info(Request $request): array
    {
        $out = [];
        foreach (['technical_condition' => ['Technical condition', 1000], 'reason_for_decommissioning' => ['Reason', 1000], 'decommissioning_date' => ['Date', 50]] as $key => [$label, $max]) {
            $v = trim((string) $request->input($key));
            abort_if(mb_strlen($v) > $max, 400, "$label must be at most $max characters");
            $out[$key] = $v === '' ? null : $v;
        }

        return $out;
    }
}
