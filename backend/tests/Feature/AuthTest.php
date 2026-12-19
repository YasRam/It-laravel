<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class AuthTest extends TestCase
{
    public function test_admin_from_first_run_can_sign_in(): void
    {
        $this->login('admin', 'Initial-Admin-9')
            ->assertOk()
            ->assertJsonPath('user.username', 'admin')
            ->assertJsonPath('user.role', 'admin')
            ->assertJsonPath('user.access.all', true);
        $this->getJson('/api/me')->assertOk()->assertJsonPath('username', 'admin');
    }

    public function test_wrong_password_and_unknown_user_give_the_same_answer(): void
    {
        $this->login('admin', 'nope')->assertStatus(401)->assertJson(['error' => 'Invalid username or password']);
        $this->login('ghost', 'nope')->assertStatus(401)->assertJson(['error' => 'Invalid username or password']);
    }

    public function test_missing_fields_are_rejected(): void
    {
        $this->postJson('/api/login', ['username' => 'admin'])->assertStatus(400)->assertJson(['error' => 'Username and password required']);
    }

    public function test_account_locks_after_repeated_failures(): void
    {
        $this->makeUser('alice', ['provider' => $this->mainOffice()]);
        for ($i = 0; $i < 5; $i++) {
            $this->login('alice', 'wrong')->assertStatus(401);
        }
        $this->login('alice')->assertStatus(423);
        $this->assertTrue(User::where('username', 'alice')->first()->isLocked());
    }

    public function test_disabled_account_cannot_sign_in(): void
    {
        $this->makeUser('bob', ['viewer' => $this->mainOffice()], ['active' => false]);
        $this->login('bob')->assertStatus(403)->assertJson(['error' => 'Account is disabled']);
    }

    public function test_unauthenticated_calls_get_401(): void
    {
        $this->getJson('/api/me')->assertStatus(401)->assertJson(['error' => 'Authentication required']);
        $this->getJson('/api/devices')->assertStatus(401);
    }

    public function test_forced_password_change_blocks_everything_else(): void
    {
        $this->makeUser('carol', ['provider' => $this->mainOffice()], ['must_change_password' => true]);
        $this->login('carol')->assertOk()->assertJsonPath('user.must_change_password', true);
        $this->getJson('/api/devices')->assertStatus(403)->assertJson(['error' => 'Password change required']);
        $this->getJson('/api/me')->assertOk();

        $this->postJson('/api/change-password', ['current_password' => 'Secret-pass-1', 'new_password' => 'carol-new-1'])
            ->assertStatus(400)->assertJson(['error' => 'Password must not contain the username']);
        $this->postJson('/api/change-password', ['current_password' => 'Secret-pass-1', 'new_password' => 'Brand-new-pass-2'])
            ->assertOk()->assertJsonPath('user.must_change_password', false);
        $this->getJson('/api/devices')->assertOk();
    }

    public function test_password_rules(): void
    {
        $this->actingAs($this->admin(), 'web');
        $cases = ['short' => 'Password must be at least 8 characters', 'aaaaaaaaaa' => 'Password is too easy to guess'];
        foreach ($cases as $password => $error) {
            $this->postJson('/api/users', ['username' => 'dave', 'password' => $password])->assertStatus(400)->assertJson(['error' => $error]);
        }
    }

    public function test_node_era_bcrypt_and_sha256_hashes_still_work_and_are_upgraded(): void
    {
        $user = $this->makeUser('legacy', ['viewer' => $this->mainOffice()]);
        // bcryptjs wrote $2a$/$2b$; very old accounts had unsalted SHA-256.
        User::whereKey($user->id)->update(['password' => str_replace('$2y$', '$2b$', password_hash('Secret-pass-1', PASSWORD_BCRYPT))]);
        $this->login('legacy')->assertOk();
        $this->assertStringStartsWith('$2y$', User::find($user->id)->password);

        User::whereKey($user->id)->update(['password' => hash('sha256', 'Old-pass-123')]);
        $this->postJson('/api/logout');
        $this->login('legacy', 'Old-pass-123')->assertOk();
        $this->assertStringStartsWith('$2y$', User::find($user->id)->password);
    }

    public function test_forgot_password_answers_the_same_for_unknown_accounts(): void
    {
        $this->postJson('/api/forgot-password', ['identifier' => 'nobody'])->assertOk()->assertJson(['ok' => true]);
        $this->postJson('/api/forgot-password', ['identifier' => ''])->assertStatus(400);
    }

    public function test_logout(): void
    {
        $this->login('admin', 'Initial-Admin-9')->assertOk();
        $this->postJson('/api/logout')->assertOk();
        $this->getJson('/api/me')->assertStatus(401);
    }
}
