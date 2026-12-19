<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use App\Support\Permissions;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Copies the data of the Node.js version (Postgres / Supabase) into this MySQL database.
 *
 * The MySQL database is emptied first. Ids are kept, so links between records stay right.
 * Passwords keep working: their hashes are copied, and upgraded at each user's next login.
 */
class ImportLegacy extends Command
{
    protected $signature = 'import:legacy {--force : Do not ask before emptying the MySQL database}';

    protected $description = 'Import locations, users, roles, device types and devices from the old Postgres database (LEGACY_DATABASE_URL)';

    private Connection $old;

    public function handle(): int
    {
        if (! config('database.connections.legacy.url')) {
            $this->error('Set LEGACY_DATABASE_URL in .env to the old Postgres connection string.');

            return self::FAILURE;
        }
        $this->old = DB::connection('legacy');
        $this->old->getPdo(); // fail early when the old database cannot be reached

        $target = config('database.connections.'.config('database.default').'.database');
        if (! $this->option('force') && ! $this->confirm("This empties the database \"$target\" and fills it from the old one. Continue?")) {
            return self::FAILURE;
        }

        $this->call('migrate:fresh', ['--force' => true]);
        foreach (Permissions::all() as $name) {
            Permission::findOrCreate($name, 'web');
        }

        $this->copy('locations', fn ($r) => ['id' => $r->id, 'name' => $r->name, 'created_at' => $this->time($r->created_at)]);
        $this->copy('places', fn ($r) => [
            'id' => $r->id, 'location_id' => $r->location_id, 'name' => $r->name, 'created_at' => $this->time($r->created_at),
        ]);
        $this->users();
        $this->roles();
        $this->deviceTypes();
        $this->devices();
        $this->decommissioning();

        // What the old database did not have: built-in roles and default device types.
        $this->call('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->info('Done.');

        return self::SUCCESS;
    }

    /** Copies every row of an old table through $map, in batches. */
    private function copy(string $table, callable $map, ?string $into = null, string $order = 'id'): void
    {
        $count = 0;
        $this->old->table($table)->orderBy($order)->chunk(500, function ($rows) use ($map, $into, $table, &$count) {
            $data = $rows->map($map)->filter()->values()->all();
            DB::table($into ?? $table)->insert($data);
            $count += count($data);
        });
        $this->line(sprintf('  %-24s %d', $into ?? $table, $count));
    }

    private function users(): void
    {
        $columns = $this->old->getSchemaBuilder()->getColumnListing('users');
        $has = fn ($c) => in_array($c, $columns, true);
        $this->copy('users', fn ($r) => [
            'id' => $r->id,
            'username' => $r->username,
            'email' => $has('email') && $r->email ? mb_strtolower($r->email) : null,
            // Same bcrypt hash; PHP reads Node's $2a$/$2b$ as $2y$. Old SHA-256 hashes are kept as they are.
            'password' => preg_replace('/^\$2[ab]\$/', '\$2y\$', $r->password_hash),
            'is_admin' => $r->role === 'admin',
            'location_id' => $r->location_id,
            'full_name' => $has('full_name') ? $r->full_name : null,
            'phone' => $has('phone') ? $r->phone : null,
            'department' => $has('department') ? $r->department : null,
            'active' => $has('active') ? (bool) $r->active : true,
            'must_change_password' => $has('must_change_password') ? (bool) $r->must_change_password : false,
            'last_login_at' => $has('last_login_at') ? $this->time($r->last_login_at) : null,
            'created_at' => $this->time($r->created_at),
        ]);
    }

    /** Roles and each user's role per location (older accounts: their single role in their location). */
    private function roles(): void
    {
        $hasRoles = $this->old->getSchemaBuilder()->hasTable('roles');
        $roleIds = []; // old role id => new role id
        if ($hasRoles) {
            foreach ($this->old->table('roles')->orderBy('id')->get() as $r) {
                $role = Role::create(['name' => $r->name, 'base' => $r->base, 'built_in' => (bool) $r->built_in, 'guard_name' => 'web']);
                $role->syncPermissions(Permissions::read(json_decode($r->permissions, true) ?: []) ?? []);
                $roleIds[$r->id] = $role->id;
            }
        }
        foreach (Permissions::builtIn() as $b) {
            if (! Role::where('name', $b['name'])->exists()) {
                Role::create(['name' => $b['name'], 'base' => $b['base'], 'built_in' => true, 'guard_name' => 'web'])->syncPermissions($b['permissions']);
            }
        }

        $morph = (new User)->getMorphClass();
        $rows = [];
        $assigned = [];
        if ($hasRoles && $this->old->getSchemaBuilder()->hasTable('user_locations')) {
            foreach ($this->old->table('user_locations')->get() as $ul) {
                $rows[] = ['role_id' => $roleIds[$ul->role_id], 'location_id' => $ul->location_id, 'model_type' => $morph, 'model_id' => $ul->user_id];
                $assigned[$ul->user_id] = true;
            }
        }
        foreach ($this->old->table('users')->whereNotNull('location_id')->where('role', '!=', 'admin')->get(['id', 'role', 'location_id']) as $u) {
            if (! isset($assigned[$u->id]) && ($roleId = Role::where('name', $u->role)->value('id'))) {
                $rows[] = ['role_id' => $roleId, 'location_id' => $u->location_id, 'model_type' => $morph, 'model_id' => $u->id];
            }
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table(config('permission.table_names.model_has_roles'))->insert($chunk);
        }
        $this->line(sprintf('  %-24s %d', 'roles', Role::count()));
        $this->line(sprintf('  %-24s %d', 'user roles per location', count($rows)));
    }

    private function deviceTypes(): void
    {
        $columns = $this->old->getSchemaBuilder()->getColumnListing('device_types');
        $has = fn ($c) => in_array($c, $columns, true);
        $this->copy('device_types', fn ($r) => [
            'id' => $r->id,
            'name' => mb_strtolower($r->name),
            'name_ar' => $has('name_ar') ? $r->name_ar : null,
            'name_en' => $has('name_en') ? $r->name_en : null,
            'category' => $r->category,
            'icon' => $r->icon,
            'position' => $has('position') ? $r->position : 0,
            'created_at' => $this->time($r->created_at),
        ]);
        if ($this->old->getSchemaBuilder()->hasTable('device_type_fields')) {
            $this->copy('device_type_fields', fn ($r) => [
                'id' => $r->id, 'device_type_id' => $r->type_id, 'key' => $r->key, 'label_ar' => $r->label_ar,
                'label_en' => $r->label_en, 'kind' => $r->kind, 'options' => $r->options, 'required' => (bool) $r->required,
                'position' => $r->position,
            ]);
        }
    }

    private function devices(): void
    {
        // Devices stored their type as text; a type that no longer exists is added back.
        $typeIds = DB::table('device_types')->pluck('id', 'name')->all();
        foreach ($this->old->table('devices')->distinct()->pluck('type') as $name) {
            $key = mb_strtolower(trim($name));
            if (! isset($typeIds[$key])) {
                $typeIds[$key] = DB::table('device_types')->insertGetId([
                    'name' => mb_substr($key, 0, 50), 'category' => 'other', 'icon' => Str::slug($key),
                    'position' => (int) DB::table('device_types')->max('position') + 1, 'created_at' => now(),
                ]);
            }
        }
        $statuses = ['active', 'inactive', 'maintenance'];
        $this->copy('devices', fn ($r) => [
            'id' => $r->id,
            'device_type_id' => $typeIds[mb_strtolower(trim($r->type))],
            'label' => $r->label, 'model' => $r->model, 'serial_number' => $r->serial_number, 'user' => $r->user,
            'status' => in_array($r->status, $statuses, true) ? $r->status : 'active',
            'location' => $r->location, 'purchase_date' => $r->purchase_date, 'notes' => $r->notes,
            'technical_condition' => $r->technical_condition, 'reason_for_decommissioning' => $r->reason_for_decommissioning,
            'decommissioning_date' => $r->decommissioning_date, 'place_id' => $r->place_id,
            'map_x' => $r->map_x, 'map_y' => $r->map_y, 'net_type' => $r->net_type,
            'created_at' => $this->time($r->created_at),
        ]);
        // Internet source refers to other devices, so it is set once they all exist.
        foreach ($this->old->table('devices')->whereNotNull('net_via_id')->get(['id', 'net_via_id']) as $r) {
            DB::table('devices')->where('id', $r->id)->update(['net_via_id' => $r->net_via_id]);
        }
        $this->copy('device_specs', fn ($r) => [
            'id' => $r->id, 'device_id' => $r->device_id, 'key' => mb_substr($r->key, 0, 100), 'value' => $r->value, 'position' => $r->position,
        ]);
    }

    private function decommissioning(): void
    {
        $this->copy('decommission_requests', fn ($r) => [
            'id' => $r->id, 'device_id' => $r->device_id, 'requested_by' => $r->requested_by,
            'technical_condition' => $r->technical_condition, 'reason_for_decommissioning' => $r->reason_for_decommissioning,
            'decommissioning_date' => $r->decommissioning_date, 'status' => $r->status, 'created_at' => $this->time($r->created_at),
        ]);
        $this->copy('decommissioned_devices', fn ($r) => [
            'id' => $r->id, 'original_device_id' => $r->original_device_id, 'location_id' => $r->location_id,
            'type' => mb_substr(mb_strtolower($r->type), 0, 50), 'model' => $r->model, 'serial_number' => $r->serial_number,
            'user' => $r->user, 'status' => 'decommissioned', 'location' => $r->location, 'purchase_date' => $r->purchase_date,
            'notes' => $r->notes, 'technical_condition' => $r->technical_condition,
            'reason_for_decommissioning' => $r->reason_for_decommissioning, 'decommissioning_date' => $r->decommissioning_date,
            'device_created_at' => $this->time($r->created_at), 'decommissioned_at' => $this->time($r->decommissioned_at),
        ]);
    }

    /** Postgres timestamptz to MySQL (UTC). */
    private function time(?string $value): ?string
    {
        return $value ? Carbon::parse($value)->utc()->format('Y-m-d H:i:s') : null;
    }
}
