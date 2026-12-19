<?php

namespace App\Support;

/**
 * Permissions are "screen.action" strings. A role is a set of them; a user gets one role per
 * location. Admins (users.is_admin) may do everything everywhere.
 */
final class Permissions
{
    public const SCREENS = [
        'todos' => ['view', 'create', 'edit', 'delete'],
        'tickets' => ['view', 'create', 'manage', 'delete'],
        'devices' => ['view', 'create', 'edit', 'delete'],
        'maps' => ['view', 'create', 'edit', 'delete'],
        'device_types' => ['view', 'create', 'edit', 'delete'],
        'locations' => ['view', 'create', 'edit', 'delete'],
        'requests' => ['view', 'create', 'approve'],
    ];

    /** Base kinds of account, weakest first. */
    public const BASE_RANK = ['viewer' => 1, 'user' => 2, 'provider' => 3];

    /** @return list<string> every permission */
    public static function all(): array
    {
        $out = [];
        foreach (self::SCREENS as $screen => $actions) {
            foreach ($actions as $action) {
                $out[] = "$screen.$action";
            }
        }

        return $out;
    }

    /**
     * Built-in roles: what provider / user / viewer could do before custom roles, and a role that
     * may only open helpdesk tickets.
     *
     * @return list<array{name: string, base: string, permissions: list<string>}>
     */
    public static function builtIn(): array
    {
        $all = self::all();
        $view = array_map(fn ($s) => "$s.view", array_keys(self::SCREENS));

        return [
            ['name' => 'provider', 'base' => 'provider', 'permissions' => array_values(array_diff($all, ['devices.delete', 'maps.delete', 'tickets.delete', 'locations.create', 'locations.delete']))],
            ['name' => 'user', 'base' => 'user', 'permissions' => array_values(array_merge(
                array_diff($view, ['tickets.view']),
                ['todos.create', 'todos.edit', 'todos.delete', 'tickets.create', 'devices.create', 'devices.edit', 'maps.create', 'maps.edit', 'locations.edit', 'requests.create'],
            ))],
            ['name' => 'viewer', 'base' => 'viewer', 'permissions' => array_values(array_diff($view, ['requests.view']))],
            ['name' => 'requester', 'base' => 'user', 'permissions' => ['tickets.create']],
        ];
    }

    /** Only known permissions, without duplicates; null when not a list. */
    public static function read(mixed $list): ?array
    {
        if (! is_array($list) || ! array_is_list($list)) {
            return null;
        }

        return array_values(array_unique(array_intersect(array_map('strval', $list), self::all())));
    }
}
