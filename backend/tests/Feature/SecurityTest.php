<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    public function test_passwords_are_hashed_and_never_returned(): void
    {
        $this->actingAs($this->admin(), 'web');
        $res = $this->postJson('/api/users', ['username' => 'kim', 'password' => 'Secret-pass-9'])->assertCreated();
        $this->assertArrayNotHasKey('password', $res->json());
        $this->assertStringStartsWith('$2y$', User::where('username', 'kim')->value('password'));
        $this->assertStringNotContainsString('Secret-pass-9', $this->getJson('/api/users')->getContent());
    }

    public function test_requests_from_other_sites_get_no_session(): void
    {
        // Same credentials, but from a host that is not the Next.js app: no session, so not signed in.
        $this->withHeaders(['Origin' => 'https://evil.example', 'Referer' => 'https://evil.example/'])
            ->postJson('/api/login', ['username' => 'admin', 'password' => 'Initial-Admin-9'])
            ->assertStatus(403);
        $this->assertFalse(auth('web')->check());
    }

    public function test_csrf_token_is_required_from_the_browser(): void
    {
        // Tests normally skip CSRF checks; turn them on for this one.
        $this->app->instance(ValidateCsrfToken::class, new class($this->app, $this->app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
        $this->postJson('/api/login', ['username' => 'admin', 'password' => 'Initial-Admin-9'])->assertStatus(419);
    }

    public function test_unknown_api_route_is_json_404(): void
    {
        $this->getJson('/api/nothing-here')->assertStatus(404)->assertJson(['error' => 'Not found']);
    }

    public function test_requester_only_sees_what_their_role_allows(): void
    {
        $this->actingAs($this->makeUser('rex', ['requester' => $this->mainOffice()]), 'web');
        $this->getJson('/api/me')->assertOk()->assertJsonPath('access.any', ['tickets.create']);
        $this->getJson('/api/devices')->assertStatus(403);
        $this->postJson('/api/locations', ['name' => 'x'])->assertStatus(403);
    }
}
