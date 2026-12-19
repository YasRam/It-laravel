<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\Role;
use App\Models\User;
use Tests\TestCase;

class UsersAndRolesTest extends TestCase
{
    public function test_only_admins_manage_users_and_roles(): void
    {
        $this->actingAs($this->makeUser('prov', ['provider' => $this->mainOffice()]), 'web');
        $this->getJson('/api/users')->assertStatus(403);
        $this->getJson('/api/roles')->assertStatus(403);
        $this->postJson('/api/users', ['username' => 'x', 'password' => 'Secret-pass-9'])->assertStatus(403);
    }

    public function test_admin_creates_user_with_roles_per_location(): void
    {
        $this->actingAs($this->admin(), 'web');
        $branch = Location::create(['name' => 'Branch']);
        $provider = Role::where('name', 'provider')->first();
        $viewer = Role::where('name', 'viewer')->first();

        $res = $this->postJson('/api/users', [
            'username' => 'eve', 'password' => 'Secret-pass-9', 'role' => 'provider', 'email' => 'Eve@Example.com',
            'access' => [['location_id' => $this->mainOffice()->id, 'role_id' => $viewer->id], ['location_id' => $branch->id, 'role_id' => $provider->id]],
        ])->assertCreated();

        $res->assertJsonPath('role', 'provider')->assertJsonPath('email', 'eve@example.com')
            ->assertJsonPath('must_change_password', true)->assertJsonCount(2, 'access');
        $this->assertSame($this->mainOffice()->id, $res->json('location_id'));
    }

    public function test_user_validation(): void
    {
        $this->actingAs($this->admin(), 'web');
        $this->postJson('/api/users', ['username' => 'admin', 'password' => 'Secret-pass-9'])->assertStatus(400)->assertJson(['error' => 'Username already exists']);
        $this->postJson('/api/users', ['username' => 'z', 'password' => 'Secret-pass-9', 'access' => [['location_id' => 999, 'role_id' => 1]]])
            ->assertStatus(400)->assertJson(['error' => 'Invalid location']);
        $loc = $this->mainOffice()->id;
        $this->postJson('/api/users', ['username' => 'z', 'password' => 'Secret-pass-9', 'access' => [['location_id' => $loc, 'role_id' => 1], ['location_id' => $loc, 'role_id' => 2]]])
            ->assertStatus(400)->assertJson(['error' => 'A location can only appear once']);
    }

    public function test_last_admin_and_self_protection(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin, 'web');
        $this->deleteJson("/api/users/{$admin->id}")->assertStatus(400)->assertJson(['error' => 'Cannot delete your own account']);
        $this->patchJson("/api/users/{$admin->id}", ['active' => false])->assertStatus(400);
        $this->patchJson("/api/users/{$admin->id}", ['role' => 'user'])->assertStatus(400)->assertJson(['error' => 'You cannot change your own role']);
    }

    public function test_admin_reset_forces_password_change(): void
    {
        $this->actingAs($this->admin(), 'web');
        $u = $this->makeUser('frank', ['viewer' => $this->mainOffice()]);
        $this->patchJson("/api/users/{$u->id}", ['password' => 'Another-pass-7'])->assertOk()->assertJsonPath('must_change_password', true);
    }

    public function test_delete_user(): void
    {
        $this->actingAs($this->admin(), 'web');
        $u = $this->makeUser('gina', ['viewer' => $this->mainOffice()]);
        $this->deleteJson("/api/users/{$u->id}")->assertNoContent();
        $this->assertNull(User::find($u->id));
    }

    public function test_roles_crud(): void
    {
        $this->actingAs($this->admin(), 'web');
        $list = $this->getJson('/api/roles')->assertOk();
        $this->assertArrayHasKey('devices', $list->json('screens'));
        $this->assertContains('provider', array_column($list->json('roles'), 'name'));

        $id = $this->postJson('/api/roles', ['name' => 'Tech', 'base' => 'user', 'permissions' => ['devices.view', 'devices.edit', 'bogus']])
            ->assertCreated()->assertJsonPath('permissions', ['devices.view', 'devices.edit'])->json('id');
        $this->postJson('/api/roles', ['name' => 'tech', 'base' => 'user', 'permissions' => []])->assertStatus(400);
        $this->putJson("/api/roles/$id", ['permissions' => ['devices.view']])->assertOk()->assertJsonPath('permissions', ['devices.view']);

        $u = $this->makeUser('hank', [[$this->mainOffice(), Role::find($id)]]);
        $this->deleteJson("/api/roles/$id")->assertStatus(400);
        $u->setLocationRoles([]);
        $this->deleteJson("/api/roles/$id")->assertNoContent();

        $builtIn = Role::where('name', 'viewer')->first();
        $this->putJson("/api/roles/{$builtIn->id}", ['name' => 'watcher'])->assertStatus(400)->assertJson(['error' => 'Built-in roles cannot be renamed']);
        $this->deleteJson("/api/roles/{$builtIn->id}")->assertStatus(400);
    }

    public function test_role_change_takes_effect_on_next_request(): void
    {
        $role = Role::create(['name' => 'Seer', 'base' => 'viewer', 'guard_name' => 'web']);
        $role->syncPermissions(['devices.view']);
        $u = $this->makeUser('ivy', [[$this->mainOffice(), $role]]);
        $this->actingAs($u, 'web');
        $this->getJson('/api/devices')->assertOk();

        $role->syncPermissions([]);
        $u->accessCache = null;
        $this->getJson('/api/devices')->assertStatus(403);
    }
}
