<?php

namespace Tests;

use App\Models\Location;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    /** Every test starts from the seeded database: built-in roles, device types, Main Office, admin. */
    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        // Requests come from the Next.js app, like in the browser (so Sanctum uses the session).
        $this->withHeaders(['Origin' => 'http://localhost:3000', 'Accept' => 'application/json']);
    }

    protected function admin(): User
    {
        return User::where('username', 'admin')->firstOrFail();
    }

    protected function mainOffice(): Location
    {
        return Location::where('name', 'Main Office')->firstOrFail();
    }

    /**
     * A normal account with a role per location, e.g. ['provider' => $location] or
     * [[$location, $role], ...].
     */
    protected function makeUser(string $username, array $roles = [], array $attributes = []): User
    {
        $user = User::create([
            'username' => $username,
            'password' => 'Secret-pass-1',
            ...$attributes,
        ]);
        $rows = [];
        foreach ($roles as $key => $value) {
            [$location, $role] = is_array($value) ? $value : [$value, $key];
            $roleId = $role instanceof Role ? $role->id : Role::where('name', $role)->value('id');
            $rows[] = ['location_id' => $location->id, 'role_id' => $roleId];
        }
        if ($rows) {
            $user->setLocationRoles($rows);
        }

        return $user;
    }

    /** Signs in through the API (session cookie), like the frontend. */
    protected function login(string $username, string $password = 'Secret-pass-1')
    {
        return $this->postJson('/api/login', ['username' => $username, 'password' => $password]);
    }
}
