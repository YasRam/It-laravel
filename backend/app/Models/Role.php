<?php

namespace App\Models;

use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role as SpatieRole;

/** A named set of permissions, given to users per location. Shared by every location. */
class Role extends SpatieRole
{
    protected $casts = ['built_in' => 'boolean'];

    /** Number of users who have this role in at least one location. */
    public function userCount(): int
    {
        return DB::table(config('permission.table_names.model_has_roles'))
            ->where('role_id', $this->id)->distinct()->count('model_id');
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'base' => $this->base,
            'built_in' => (bool) $this->built_in,
            'permissions' => $this->permissions->pluck('name')->values()->all(),
            'created_at' => $this->created_at,
        ];
    }
}
