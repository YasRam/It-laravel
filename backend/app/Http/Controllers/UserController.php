<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Models\Role;
use App\Models\User;
use App\Rules\StrongPassword;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Accounts (admins only). A user is an admin, or has one role per location. */
class UserController extends Controller
{
    public function index(Request $request)
    {
        $users = User::with('location')
            ->when($request->integer('location_id'), fn ($q, $lid) => $q->where('location_id', $lid))
            ->orderBy('username')->get();

        return $users->map(fn ($u) => $this->toApi($u));
    }

    public function show(int $id)
    {
        return $this->toApi($this->find($id));
    }

    public function store(Request $request)
    {
        $username = $this->username($request->input('username'));
        $password = $request->input('password');
        if (! is_string($password) || trim($password) === '') {
            abort(400, 'Password is required');
        }
        if ($error = StrongPassword::check($password, $username)) {
            abort(400, $error);
        }
        abort_if(User::whereRaw('LOWER(username) = ?', [mb_strtolower($username)])->exists(), 400, 'Username already exists');
        $isAdmin = $this->isAdminRole($request->input('role')) ?? false;
        $access = $this->readAccess($request->input('access'));

        $user = DB::transaction(function () use ($request, $username, $password, $isAdmin, $access) {
            $user = new User([
                'username' => $username,
                'password' => $password,
                'is_admin' => $isAdmin,
                'location_id' => $this->locationId($request->input('location_id')),
                'email' => $this->email($request->input('email')),
                // The admin chose this password, so the new user must replace it at first login.
                'must_change_password' => true,
                ...$this->profile($request),
            ]);
            $user->save();
            if ($access !== null && ! $isAdmin) {
                $user->setLocationRoles($access);
            }

            return $user;
        });

        return response()->json($this->toApi($user->fresh('location')), 201);
    }

    public function update(Request $request, int $id)
    {
        $user = $this->find($id);
        $me = $request->user();
        $endSessions = false;

        $user->fill($this->profile($request));
        if ($request->has('active') && (bool) $request->input('active') !== $user->active) {
            if (! $request->input('active')) {
                abort_if($user->id === $me->id, 400, 'You cannot disable your own account');
                abort_if($user->is_admin && User::where('is_admin', true)->where('active', true)->count() <= 1, 400, 'Cannot disable the last admin');
                $endSessions = true;
            }
            $user->active = (bool) $request->input('active');
        }
        if ($request->boolean('unlock')) {
            $user->forceFill(['failed_logins' => 0, 'locked_until' => null]);
        }
        if ($request->has('email')) {
            $user->email = $this->email($request->input('email'), $user->id);
        }
        $username = $request->input('username');
        if (is_string($username) && trim($username) !== '') {
            $name = $this->username($username);
            abort_if(User::whereRaw('LOWER(username) = ?', [mb_strtolower($name)])->where('id', '!=', $user->id)->exists(), 400, 'Username already exists');
            $user->username = $name;
        }
        $password = $request->input('password');
        if (is_string($password) && trim($password) !== '') {
            if ($error = StrongPassword::check($password, $user->username)) {
                abort(400, $error);
            }
            $user->password = $password;
            if ($user->id !== $me->id) {
                // Admin reset someone else's password: they must pick their own and are signed out.
                $user->forceFill(['must_change_password' => true, 'failed_logins' => 0, 'locked_until' => null]);
                $endSessions = true;
            }
        }
        $isAdmin = $this->isAdminRole($request->input('role'));
        if ($isAdmin !== null && $isAdmin !== $user->is_admin) {
            abort_if($user->id === $me->id, 400, 'You cannot change your own role');
            abort_if($user->is_admin && User::where('is_admin', true)->count() <= 1, 400, 'Cannot remove the last admin');
            $user->is_admin = $isAdmin;
        }
        if ($request->has('location_id')) {
            $user->location_id = $this->locationId($request->input('location_id'));
        }
        $access = $this->readAccess($request->input('access'));

        DB::transaction(function () use ($user, $access, $endSessions) {
            $user->save();
            if ($access !== null && ! $user->is_admin) {
                $user->setLocationRoles($access);
            }
            if ($endSessions) {
                $user->endSessions();
            }
        });

        return $this->toApi($user->fresh('location'));
    }

    public function destroy(Request $request, int $id)
    {
        abort_if($id === $request->user()->id, 400, 'Cannot delete your own account');
        $user = $this->find($id);
        abort_if($user->is_admin && User::where('is_admin', true)->count() <= 1, 400, 'Cannot delete the last admin');
        DB::transaction(function () use ($user) {
            $user->setLocationRoles([]);
            $user->endSessions();
            $user->delete();
        });

        return response()->noContent();
    }

    private function find(int $id): User
    {
        return User::with('location')->find($id) ?? abort(404, 'User not found');
    }

    private function toApi(User $u): array
    {
        return [
            'id' => $u->id,
            'username' => $u->username,
            'email' => $u->email,
            'role' => $u->roleName(),
            'location_id' => $u->location_id,
            'created_at' => $u->created_at,
            'location_name' => $u->location?->name,
            'full_name' => $u->full_name,
            'phone' => $u->phone,
            'department' => $u->department,
            'active' => $u->active,
            'must_change_password' => $u->must_change_password,
            'last_login_at' => $u->last_login_at,
            'locked' => $u->isLocked(),
            'teams' => null,
            'access' => $u->locationRoles(),
        ];
    }

    /** "admin" makes an admin; any other role name a normal account (its roles come from `access`). */
    private function isAdminRole(mixed $role): ?bool
    {
        if ($role === null || $role === '') {
            return null;
        }
        $r = mb_strtolower(trim((string) $role));
        abort_unless(in_array($r, ['admin', 'user', 'provider', 'viewer'], true), 400, 'Role must be one of: admin, user, provider, viewer');

        return $r === 'admin';
    }

    private function username(mixed $value): string
    {
        $u = trim((string) $value);
        abort_if($u === '', 400, 'Username is required');
        abort_if(mb_strlen($u) > 50, 400, 'Username must be at most 50 characters');

        return $u;
    }

    /** Optional e-mail (password reset, notifications). Empty clears it. */
    private function email(mixed $value, int $exceptId = 0): ?string
    {
        $e = mb_strtolower(trim((string) $value));
        if ($e === '') {
            return null;
        }
        abort_if(mb_strlen($e) > 200 || ! filter_var($e, FILTER_VALIDATE_EMAIL), 400, 'Invalid e-mail address');
        abort_if(User::where('email', $e)->where('id', '!=', $exceptId)->exists(), 400, 'E-mail already in use');

        return $e;
    }

    private function locationId(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($id === false, 400, 'Invalid location');
        abort_unless(Location::whereKey($id)->exists(), 400, 'Invalid location');

        return $id;
    }

    /** Full name, phone and department, only those sent. Empty clears one. */
    private function profile(Request $request): array
    {
        $out = [];
        foreach (['full_name' => ['Full name', 100], 'phone' => ['Phone', 30], 'department' => ['Department', 100]] as $key => [$label, $max]) {
            if (! $request->has($key)) {
                continue;
            }
            $v = trim((string) $request->input($key));
            abort_if(mb_strlen($v) > $max, 400, "$label must be at most $max characters");
            $out[$key] = $v === '' ? null : $v;
        }

        return $out;
    }

    /**
     * The user's role per location: [{ location_id, role_id }], each location once. Null when not sent.
     *
     * @return list<array{location_id: int, role_id: int}>|null
     */
    private function readAccess(mixed $list): ?array
    {
        if ($list === null) {
            return null;
        }
        abort_unless(is_array($list) && array_is_list($list) && count($list) <= 200, 400, 'access must be a list');
        $out = [];
        foreach ($list as $row) {
            $lid = filter_var($row['location_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $rid = filter_var($row['role_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            abort_if(! $lid || ! $rid, 400, 'Every row needs a location and a role');
            abort_if(isset($out[$lid]), 400, 'A location can only appear once');
            abort_unless(Location::whereKey($lid)->exists(), 400, 'Invalid location');
            abort_unless(Role::whereKey($rid)->exists(), 400, 'Invalid role');
            $out[$lid] = ['location_id' => $lid, 'role_id' => $rid];
        }

        return array_values($out);
    }
}
