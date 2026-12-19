<?php

namespace App\Http\Controllers;

use App\Models\Device;
use App\Models\Location;
use App\Models\User;
use App\Support\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LocationController extends Controller
{
    public function index()
    {
        return Location::orderBy('name')->get(['id', 'name', 'created_at']);
    }

    public function store(Request $request)
    {
        $name = $this->name($request);
        abort_if(Location::whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->exists(), 400, 'Location already exists');

        return response()->json(Location::create(['name' => $name]), 201);
    }

    public function update(Request $request, int $id)
    {
        $name = $this->name($request);
        $location = Location::find($id) ?? abort(404, 'Location not found');
        abort_unless(Access::canAccessLocation($request->user(), $location->id), 403, 'Access denied to this location');
        abort_if(Location::whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->where('id', '!=', $id)->exists(), 400, 'Location name already exists');
        $location->update(['name' => $name]);

        return $location;
    }

    /** Its places go with it. Not while devices or users are there. */
    public function destroy(Request $request, int $id)
    {
        $location = Location::find($id) ?? abort(404, 'Location not found');
        abort_unless(Access::canAccessLocation($request->user(), $location->id), 403, 'Access denied to this location');
        abort_if(Device::whereHas('place', fn ($q) => $q->where('location_id', $id))->exists(), 400, 'Cannot delete location: some places have devices');
        $hasUsers = User::where('location_id', $id)->exists()
            || DB::table(config('permission.table_names.model_has_roles'))->where('location_id', $id)->exists();
        abort_if($hasUsers, 400, 'Cannot delete location: users are assigned to it');
        $location->delete();

        return response()->noContent();
    }

    private function name(Request $request): string
    {
        $name = trim((string) $request->input('name'));
        abort_if($name === '', 400, 'Name is required');
        abort_if(mb_strlen($name) > 100, 400, 'Name must be at most 100 characters');

        return $name;
    }
}
