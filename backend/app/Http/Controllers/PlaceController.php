<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Models\Place;
use App\Support\Access;
use Illuminate\Http\Request;

class PlaceController extends Controller
{
    /** Places of one location, or of every location the user has a role in (all for admins). */
    public function index(Request $request)
    {
        $columns = ['id', 'location_id', 'name', 'created_at'];
        if ($lid = $request->integer('location_id')) {
            abort_unless(Access::canAccessLocation($request->user(), $lid), 403, 'Access denied to this location');

            return Place::where('location_id', $lid)->orderBy('name')->get($columns);
        }
        $ids = Access::locationIds($request->user());

        return Place::when($ids !== null, fn ($q) => $q->whereIn('location_id', $ids))
            ->orderBy('location_id')->orderBy('name')->get($columns);
    }

    public function store(Request $request)
    {
        $lid = $request->integer('location_id');
        $name = $this->name($request, 'Location and name are required');
        abort_unless($lid, 400, 'Location and name are required');
        abort_unless(Access::canAccessLocation($request->user(), $lid), 403, 'Access denied to this location');
        abort_unless(Location::whereKey($lid)->exists(), 404, 'Location not found');
        abort_if(Place::where('location_id', $lid)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->exists(), 400, 'Place already exists in this location');

        return response()->json(Place::create(['location_id' => $lid, 'name' => $name]), 201);
    }

    public function update(Request $request, int $id)
    {
        $place = $this->find($request, $id);
        $name = $this->name($request, 'Name is required');
        abort_if(Place::where('location_id', $place->location_id)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->where('id', '!=', $id)->exists(), 400, 'Place name already exists in this location');
        $place->update(['name' => $name]);

        return $place;
    }

    public function destroy(Request $request, int $id)
    {
        $place = $this->find($request, $id);
        abort_if($place->devices()->exists(), 400, 'Cannot delete place: it has devices. Move or remove devices first.');
        $place->delete();

        return response()->noContent();
    }

    private function find(Request $request, int $id): Place
    {
        $place = Place::find($id) ?? abort(404, 'Place not found');
        abort_unless(Access::canAccessLocation($request->user(), $place->location_id), 403, 'Access denied');

        return $place;
    }

    private function name(Request $request, string $missing): string
    {
        $name = trim((string) $request->input('name'));
        abort_if($name === '', 400, $missing);
        abort_if(mb_strlen($name) > 100, 400, 'Name must be at most 100 characters');

        return $name;
    }
}
