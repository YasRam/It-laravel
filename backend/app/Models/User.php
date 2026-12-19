<?php

namespace App\Models;

use App\Support\Permissions;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasRoles, Notifiable;

    protected $guard_name = 'web';

    protected $fillable = [
        'username', 'email', 'password', 'is_admin', 'location_id', 'full_name', 'phone', 'department',
        'active', 'must_change_password',
    ];

    protected $hidden = ['password', 'remember_token'];

    // Same as the column defaults, so a new model has them before it is reloaded.
    protected $attributes = ['is_admin' => false, 'active' => true, 'must_change_password' => false, 'failed_logins' => 0];

    /** Access for the current request (see App\Support\Access). */
    public ?array $accessCache = null;

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'active' => 'boolean',
            'must_change_password' => 'boolean',
            'last_login_at' => 'datetime',
            'locked_until' => 'datetime',
        ];
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }

    /** Role per location: [{ location_id, role_id }]. */
    public function locationRoles(): array
    {
        return DB::table(config('permission.table_names.model_has_roles'))
            ->where('model_type', $this->getMorphClass())->where('model_id', $this->id)
            ->orderBy('location_id')->get(['location_id', 'role_id'])
            ->map(fn ($r) => ['location_id' => (int) $r->location_id, 'role_id' => (int) $r->role_id])->all();
    }

    /** "admin", or the strongest kind among the user's roles (provider > user > viewer). */
    public function roleName(): string
    {
        if ($this->is_admin) {
            return 'admin';
        }
        $bases = DB::table(config('permission.table_names.model_has_roles').' as mr')
            ->join(config('permission.table_names.roles').' as r', 'r.id', '=', 'mr.role_id')
            ->where('mr.model_type', $this->getMorphClass())->where('mr.model_id', $this->id)
            ->pluck('r.base')->all();
        $best = 'viewer';
        foreach ($bases as $base) {
            if (Permissions::BASE_RANK[$base] > Permissions::BASE_RANK[$best]) {
                $best = $base;
            }
        }

        return $bases ? $best : 'user';
    }

    /**
     * Replaces the user's roles: one role per location. The home location stays when it is still one
     * of them, else becomes the first.
     *
     * @param  list<array{location_id: int, role_id: int}>  $rows
     */
    public function setLocationRoles(array $rows): void
    {
        $table = config('permission.table_names.model_has_roles');
        DB::table($table)->where('model_type', $this->getMorphClass())->where('model_id', $this->id)->delete();
        DB::table($table)->insert(array_map(fn ($r) => [
            'role_id' => $r['role_id'],
            'location_id' => $r['location_id'],
            'model_type' => $this->getMorphClass(),
            'model_id' => $this->id,
        ], $rows));
        $locations = array_column($rows, 'location_id');
        if ($locations && ! in_array($this->location_id, $locations, true)) {
            $this->forceFill(['location_id' => $locations[0]])->save();
        }
        $this->accessCache = null;
        $this->unsetRelation('roles');
    }

    /** Ends the user's other sessions (all of them when $keepSessionId is null). */
    public function endSessions(?string $keepSessionId = null): void
    {
        DB::table('sessions')->where('user_id', $this->id)
            ->when($keepSessionId, fn ($q) => $q->where('id', '!=', $keepSessionId))
            ->delete();
    }
}
