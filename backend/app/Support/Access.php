<?php

namespace App\Support;

use App\Models\Device;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * What a user may do, per location.
 *
 * Routes name the permission they need (the "perm" middleware). The middleware checks the user has
 * it somewhere and remembers it for the request; canAccessLocation() then checks the user has it
 * in the location the request touches.
 */
final class Access
{
    /** Request attribute holding the permissions the current route needs (any one is enough). */
    public const NEEDED = 'needed_permissions';

    /**
     * @return array{all: bool, any: list<string>, byLocation: array<int, list<string>>, locations: list<int>|null}
     */
    public static function of(User $user): array
    {
        if ($user->is_admin) {
            return ['all' => true, 'any' => Permissions::all(), 'byLocation' => [], 'locations' => null];
        }

        return $user->accessCache ??= self::load($user);
    }

    private static function load(User $user): array
    {
        $tables = config('permission.table_names');
        $locations = DB::table($tables['model_has_roles'])
            ->where('model_type', $user->getMorphClass())->where('model_id', $user->id)
            ->orderBy('location_id')->pluck('location_id')->map(fn ($id) => (int) $id)->all();

        $rows = DB::table($tables['model_has_roles'].' as mr')
            ->join($tables['role_has_permissions'].' as rp', 'rp.role_id', '=', 'mr.role_id')
            ->join($tables['permissions'].' as p', 'p.id', '=', 'rp.permission_id')
            ->where('mr.model_type', $user->getMorphClass())->where('mr.model_id', $user->id)
            ->get(['mr.location_id', 'p.name']);

        $byLocation = array_fill_keys($locations, []);
        foreach ($rows as $row) {
            $byLocation[(int) $row->location_id][] = $row->name;
        }
        $any = array_values(array_unique(array_merge([], ...array_values($byLocation))));

        return ['all' => false, 'any' => $any, 'byLocation' => $byLocation, 'locations' => $locations];
    }

    /** May the user do $perm in $locationId, or anywhere when it is null? */
    public static function can(User $user, string $perm, ?int $locationId = null): bool
    {
        $a = self::of($user);
        if ($a['all']) {
            return true;
        }
        if ($locationId === null) {
            return in_array($perm, $a['any'], true);
        }

        return in_array($perm, $a['byLocation'][$locationId] ?? [], true);
    }

    /** Locations where the user may do $perm; null means every location (admins). */
    public static function locationsWith(User $user, string $perm): ?array
    {
        $a = self::of($user);
        if ($a['all']) {
            return null;
        }

        return array_values(array_keys(array_filter($a['byLocation'], fn ($perms) => in_array($perm, $perms, true))));
    }

    /** Locations the user has any role in; null means every location (admins). */
    public static function locationIds(User $user): ?array
    {
        return self::of($user)['locations'];
    }

    /**
     * Admin: any location. Everyone else: a location they have a role in, if that role allows what
     * the current route needs there.
     */
    public static function canAccessLocation(User $user, ?int $locationId): bool
    {
        if ($user->is_admin) {
            return true;
        }
        if (! $locationId) {
            return false;
        }
        $a = self::of($user);
        if (! array_key_exists($locationId, $a['byLocation'])) {
            return false;
        }
        $needed = request()->attributes->get(self::NEEDED);
        if (! $needed) {
            return true;
        }
        foreach ($needed as $perm) {
            if (in_array($perm, $a['byLocation'][$locationId], true)) {
                return true;
            }
        }

        return false;
    }

    public static function canAccessDevice(User $user, Device $device): bool
    {
        return $user->is_admin || self::canAccessLocation($user, $device->locationId());
    }

    /** What the client needs to show the right screens and buttons (the server checks again on every call). */
    public static function forClient(User $user): array
    {
        $a = self::of($user);
        if ($a['all']) {
            return ['all' => true];
        }

        return [
            'all' => false,
            'any' => $a['any'],
            'byLocation' => (object) array_map(fn ($p) => array_values($p), $a['byLocation']),
        ];
    }
}
