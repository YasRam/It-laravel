<?php

namespace App\Http\Controllers;

use App\Models\DeviceType;
use App\Support\TypeFields;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DeviceTypeController extends Controller
{
    public function index()
    {
        return DeviceType::with('fields')->orderBy('position')->orderBy('name')->get()->map->toApi();
    }

    public function store(Request $request)
    {
        $name = $this->internalName($request);
        abort_if(DeviceType::whereRaw('LOWER(name) = ?', [$name])->exists(), 400, 'Device type already exists');
        $defs = $request->has('fields') ? TypeFields::readDefinitions($request->input('fields')) : [];
        $type = DB::transaction(function () use ($request, $name, $defs) {
            $type = DeviceType::create([
                'name' => $name,
                'name_ar' => $this->displayName($request, 'name_ar', 'Arabic name'),
                'name_en' => $this->displayName($request, 'name_en', 'English name'),
                'category' => $this->category($request) ?? 'other',
                'position' => (DeviceType::max('position') ?? 0) + 1,
            ]);
            TypeFields::saveDefinitions($type, $defs);

            return $type;
        });

        return response()->json($type->fresh('fields')->toApi(), 201);
    }

    /** New order of the types: `ids` lists every type id, first to last. */
    public function order(Request $request)
    {
        $ids = $request->input('ids');
        $valid = is_array($ids) && array_is_list($ids)
            && collect($ids)->every(fn ($id) => filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false)
            && count(array_unique($ids)) === count($ids);
        abort_unless($valid, 400, 'ids must list device type ids');
        abort_unless(count($ids) === DeviceType::count() && DeviceType::whereIn('id', $ids)->count() === count($ids), 400, 'ids must list every device type');
        DB::transaction(function () use ($ids) {
            foreach (array_values($ids) as $i => $id) {
                DeviceType::whereKey($id)->update(['position' => $i + 1]);
            }
        });

        return ['ok' => true];
    }

    public function update(Request $request, int $id)
    {
        $type = DeviceType::find($id) ?? abort(404, 'Device type not found');
        $name = $this->internalName($request);
        abort_if(DeviceType::whereRaw('LOWER(name) = ?', [$name])->where('id', '!=', $id)->exists(), 400, 'Device type already exists');
        $defs = $request->has('fields') ? TypeFields::readDefinitions($request->input('fields')) : null;
        $changes = ['name' => $name];
        if ($request->has('name_ar')) {
            $changes['name_ar'] = $this->displayName($request, 'name_ar', 'Arabic name');
        }
        if ($request->has('name_en')) {
            $changes['name_en'] = $this->displayName($request, 'name_en', 'English name');
        }
        if ($category = $this->category($request)) {
            $changes['category'] = $category;
        }
        DB::transaction(function () use ($type, $changes, $defs) {
            $type->update($changes);
            if ($defs !== null) {
                TypeFields::saveDefinitions($type, $defs);
            }
        });

        return $type->fresh('fields')->toApi();
    }

    public function destroy(int $id)
    {
        $type = DeviceType::find($id) ?? abort(404, 'Device type not found');
        abort_if($type->devices()->exists(), 400, 'Cannot delete device type: devices use it');
        $type->delete();

        return response()->noContent();
    }

    /** Devices refer to the type by id; `name` is the type's short internal name (lower case). */
    private function internalName(Request $request): string
    {
        $raw = $request->filled('name') ? $request->input('name') : $request->input('name_en');
        $name = mb_strtolower(trim((string) $raw));
        abort_if($name === '', 400, 'Name is required');
        abort_if(mb_strlen($name) > 50, 400, 'Name must be at most 50 characters');

        return $name;
    }

    private function displayName(Request $request, string $key, string $label): ?string
    {
        $v = trim((string) $request->input($key));
        abort_if(mb_strlen($v) > 80, 400, "$label must be at most 80 characters");

        return $v === '' ? null : $v;
    }

    private function category(Request $request): ?string
    {
        $c = $request->input('category');
        if ($c === null || $c === '') {
            return null;
        }
        abort_unless(in_array($c, DeviceType::CATEGORIES, true), 400, 'category must be one of: '.implode(', ', DeviceType::CATEGORIES));

        return $c;
    }
}
