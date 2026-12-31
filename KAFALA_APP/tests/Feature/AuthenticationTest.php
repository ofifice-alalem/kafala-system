<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(array $overrides = []): User
    {
        $role = Role::factory()->create([
            'code' => 'system_admin',
            'name' => 'مدير النظام',
            'permissions' => ['*'],
            'is_system' => true,
        ]);

        return User::factory()->create(array_merge([
            'role_id' => $role->id,
            'email' => 'admin@example.com',
            'username' => 'admin_user',
            'password' => Hash::make('SecretPass123!'),
            'is_active' => true,
            'last_login_at' => null,
        ], $overrides));
    }

    public function test_user_can_login_with_email_and_receives_shared_inertia_props(): void
    {
        $user = $this->createUser();
        $previousSessionId = session()->getId();

        $response = $this->post('/login', [
            'login' => 'admin@example.com',
            'password' => 'SecretPass123!',
        ]);

        $response->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($previousSessionId, session()->getId());
        $this->assertNotNull($user->fresh()->last_login_at);

        $this->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Index')
                ->where('auth.user.id', $user->id)
                ->where('auth.user.email', $user->email)
                ->where('auth.user.username', $user->username)
                ->where('auth.user.role.code', 'system_admin')
                ->where('auth.user.permissions', ['*'])
                ->missing('auth.user.password')
                ->missing('auth.user.remember_token')
                ->has('flash')
            );
    }

    public function test_user_can_login_with_username(): void
    {
        $user = $this->createUser();

        $response = $this->post('/login', [
            'login' => 'admin_user',
            'password' => 'SecretPass123!',
        ]);

        $response->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
    }

    public function test_invalid_credentials_and_inactive_user_return_same_generic_error(): void
    {
        $this->createUser(['is_active' => false]);

        $inactiveResponse = $this->from('/login')->post('/login', [
            'login' => 'admin@example.com',
            'password' => 'SecretPass123!',
        ]);
        $inactiveResponse->assertRedirect('/login');
        $inactiveResponse->assertSessionHasErrors('login');
        $this->assertGuest();
        $inactiveError = session('errors')->first('login');

        $wrongPasswordResponse = $this->from('/login')->post('/login', [
            'login' => 'admin@example.com',
            'password' => 'WrongPassword!',
        ]);
        $wrongPasswordResponse->assertRedirect('/login');
        $wrongPasswordResponse->assertSessionHasErrors('login');
        $this->assertGuest();
        $wrongPasswordError = session('errors')->first('login');

        $unknownUserResponse = $this->from('/login')->post('/login', [
            'login' => 'nobody@example.com',
            'password' => 'WrongPassword!',
        ]);
        $unknownUserResponse->assertRedirect('/login');
        $unknownUserResponse->assertSessionHasErrors('login');
        $this->assertGuest();
        $unknownUserError = session('errors')->first('login');

        $this->assertSame($wrongPasswordError, $inactiveError);
        $this->assertSame($wrongPasswordError, $unknownUserError);
    }

    public function test_repeated_failed_logins_return_http_429_with_retry_after(): void
    {
        $this->createUser();
        RateLimiter::clear('admin@example.com|127.0.0.1');

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', [
                'login' => 'admin@example.com',
                'password' => 'WrongPassword!',
            ])->assertSessionHasErrors('login');
        }

        $blockedResponse = $this->post('/login', [
            'login' => 'admin@example.com',
            'password' => 'WrongPassword!',
        ]);

        $blockedResponse->assertStatus(429);
        $this->assertNotNull($blockedResponse->headers->get('Retry-After'));
    }

    public function test_successful_login_clears_rate_limiter(): void
    {
        $this->createUser();
        RateLimiter::clear('admin@example.com|127.0.0.1');

        for ($i = 0; $i < 4; $i++) {
            $this->post('/login', [
                'login' => 'admin@example.com',
                'password' => 'WrongPassword!',
            ]);
        }

        $this->post('/login', [
            'login' => 'admin@example.com',
            'password' => 'SecretPass123!',
        ])->assertRedirect('/dashboard');

        $this->post('/logout')->assertRedirect('/login');

        // After limiter was cleared on success, another failure must not immediately 429
        $this->post('/login', [
            'login' => 'admin@example.com',
            'password' => 'WrongPassword!',
        ])->assertSessionHasErrors('login');
    }

    public function test_user_can_logout_and_session_is_invalidated(): void
    {
        $user = $this->createUser();
        $this->actingAs($user);
        $tokenBefore = session()->token();

        $response = $this->post('/logout');

        $response->assertRedirect('/login');
        $this->assertGuest();
        $this->assertNotSame($tokenBefore, session()->token());
    }
}
