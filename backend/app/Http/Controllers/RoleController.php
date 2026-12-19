<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Support\Permissions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Roles: named sets of permissions that admins give to users per location. */
class RoleController extends Controller
{
    private const BASES = ['provider', 'user', 'viewer'];

    public function index()
    {
        $roles = Role::with('permissions')->orderByDesc('built_in')->orderBy('name')->get();

        return [
            'roles' => $roles->map(fn (Role $r) => [...$r->toApi(), 'user_count' => $r->userCount()]),
            'screens' => Permissions::SCREENS,
        ];
    }

    public function store(Request $request)
    {
        $data = $this->read($request);
        abort_if(Role::whereRaw('LOWER(name) = ?', [mb_strtolower($data['name'])])->exists(), 400, 'A role with this name already exists');
        $role = DB::transaction(function () use ($data) {
            $role = Role::create(['name' => $data['name'], 'base' => $data['base'], 'guard_name' => 'web']);
            $role->syncPermissions($data['permissions']);

            return $role;
        });

        return response()->json($role->fresh('permissions')->toApi(), 201);
    }

    public function update(Request $request, int $id)
    {
        $role = Role::find($id) ?? abort(404, 'Role not found');
        $data = $this->read($request, $role);
        abort_if($role->built_in && $data['name'] !== $role->name, 400, 'Built-in roles cannot be renamed');
        abort_if(Role::whereRaw('LOWER(name) = ?', [mb_strtolower($data['name'])])->where('id', '!=', $id)->exists(), 400, 'A role with this name already exists');
        DB::transaction(function () use ($role, $data) {
            $role->update(['name' => $data['name'], 'base' => $data['base']]);
            $role->syncPermissions($data['permissions']);
        });

        return $role->fresh('permissions')->toApi();
    }

    public function destroy(int $id)
    {
        $role = Role::find($id) ?? abort(404, 'Role not found');
        abort_if($role->built_in, 400, 'Built-in roles cannot be deleted');
        abort_if($role->userCount() > 0, 400, 'This role is given to users: change their roles first');
        $role->delete();

        return response()->noContent();
    }

    /** Name, base and permissions; when editing, anything not sent keeps its value. */
    private function read(Request $request, ?Role $existing = null): array
    {
        $name = $request->has('name') || ! $existing ? trim((string) $request->input('name')) : $existing->name;
        abort_if($name === '', 400, 'Name is required');
        abort_if(mb_strlen($name) > 60, 400, 'Name must be at most 60 characters');
        $base = $request->has('base') || ! $existing ? $request->input('base') : $existing->base;
        abort_unless(in_array($base, self::BASES, true), 400, 'base must be one of: '.implode(', ', self::BASES));
        $permissions = $request->has('permissions') || ! $existing
            ? Permissions::read($request->input('permissions'))
            : $existing->permissions->pluck('name')->all();
        abort_if($permissions === null, 400, 'permissions must be a list');

        return compact('name', 'base', 'permissions');
    }
}
