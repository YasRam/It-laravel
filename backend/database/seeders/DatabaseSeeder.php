<?php

namespace Database\Seeders;

use App\Models\DeviceType;
use App\Models\Location;
use App\Models\Role;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Safe to run again: adds what is missing and never changes what an admin edited
 * (`php artisan db:seed` after each deploy).
 */
class DatabaseSeeder extends Seeder
{
    // Categories decide what a device can have: main devices get specs and components, dependent
    // devices link to main/network devices, network devices are internet sources.
    private const DEVICE_TYPES = [
        ['pc', 'main'], ['laptop', 'main'], ['server', 'main'],
        ['printer', 'dependent'], ['printer & scanner', 'dependent'], ['scanner', 'dependent'],
        ['barcode printer', 'dependent'], ['barcode scanner', 'dependent'], ['finger print', 'dependent'],
        ['monitor', 'dependent'], ['touch screen', 'dependent'], ['projector', 'dependent'],
        ['camera', 'dependent'], ['ip camera', 'dependent'], ['speaker', 'dependent'], ['mic', 'dependent'],
        ['volume', 'dependent'],
        ['router', 'network'], ['switch', 'network'], ['access point', 'network'], ['internet point', 'network'],
        ['flash internet', 'network'], ['rack', 'network'], ['ups', 'network'], ['dvr/nvr', 'network'],
        ['amplifier', 'network'],
        ['phone', 'other'], ['tablet', 'other'], ['other', 'other'],
    ];

    public function run(): void
    {
        $this->permissionsAndRoles();
        $this->deviceTypes();
        if (! Location::exists()) {
            Location::create(['name' => 'Main Office'])->places()->create(['name' => 'Floor 1']);
        }
        if (! User::exists()) {
            $this->firstUsers();
        }
    }

    private function permissionsAndRoles(): void
    {
        foreach (Permissions::all() as $name) {
            Permission::findOrCreate($name, 'web');
        }
        foreach (Permissions::builtIn() as $r) {
            if (! Role::where('name', $r['name'])->whereNull('location_id')->exists()) {
                $role = Role::create(['name' => $r['name'], 'base' => $r['base'], 'built_in' => true, 'guard_name' => 'web']);
                $role->syncPermissions($r['permissions']);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function deviceTypes(): void
    {
        $position = (int) DeviceType::max('position');
        foreach (self::DEVICE_TYPES as [$name, $category]) {
            if (! DeviceType::where('name', $name)->exists()) {
                DeviceType::create(['name' => $name, 'category' => $category, 'icon' => Str::slug($name), 'position' => ++$position]);
            }
        }
    }

    private function firstUsers(): void
    {
        $main = Location::where('name', 'Main Office')->first();
        if (config('management.seed_demo_users')) {
            // Local development only.
            User::create(['username' => 'admin', 'password' => 'admin123', 'is_admin' => true]);
            foreach (['user', 'provider', 'viewer'] as $name) {
                $user = User::create(['username' => $name, 'password' => "{$name}123", 'location_id' => $main?->id]);
                if ($main) {
                    $user->setLocationRoles([['location_id' => $main->id, 'role_id' => Role::where('name', $name)->value('id')]]);
                }
            }

            return;
        }
        // First real run: one admin, with ADMIN_PASSWORD or a random password shown once.
        $password = config('management.initial_admin_password') ?: Str::password(16, symbols: false);
        User::create([
            'username' => 'admin',
            'password' => $password,
            'is_admin' => true,
            'must_change_password' => ! config('management.initial_admin_password'),
        ]);
        if (! config('management.initial_admin_password')) {
            $this->command?->warn("Created user \"admin\" with password: $password  (change it after first login)");
        }
    }
}
