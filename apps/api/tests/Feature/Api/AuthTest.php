<?php

namespace Tests\Feature\Api;

use App\Events\ActivityLogged;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private function spaHeaders(): array
    {
        // Simula a SPA de primeira parte (Sanctum stateful) na mesma origem.
        return ['Referer' => 'http://localhost:8090', 'Origin' => 'http://localhost:8090'];
    }

    public function test_login_with_valid_credentials_returns_user_and_logs_activity(): void
    {
        $user = User::factory()->withOrganization()->create(['email' => 'owner@sissa.test']);

        $response = $this->withHeaders($this->spaHeaders())
            ->postJson('/api/auth/login', ['email' => 'owner@sissa.test', 'password' => 'password']);

        $response->assertOk()
            ->assertJsonPath('data.email', 'owner@sissa.test')
            ->assertJsonMissingPath('data.password');

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('activity_logs', ['event' => 'auth.login', 'actor_id' => $user->id]);
    }

    public function test_login_with_invalid_credentials_fails_without_leaking_details(): void
    {
        User::factory()->withOrganization()->create(['email' => 'owner@sissa.test']);

        $this->withHeaders($this->spaHeaders())
            ->postJson('/api/auth/login', ['email' => 'owner@sissa.test', 'password' => 'errada'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'Credenciais inválidas.');

        $this->assertGuest();
        $log = ActivityLog::query()->where('event', 'auth.login_failed')->firstOrFail();
        $this->assertArrayNotHasKey('email', $log->properties);
    }

    public function test_login_is_throttled_after_repeated_failures(): void
    {
        RateLimiter::clear('owner@sissa.test|127.0.0.1');
        User::factory()->withOrganization()->create(['email' => 'owner@sissa.test']);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/login', ['email' => 'owner@sissa.test', 'password' => 'errada']);
        }

        $this->postJson('/api/auth/login', ['email' => 'owner@sissa.test', 'password' => 'password'])
            ->assertStatus(429);
    }

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/auth/me')->assertUnauthorized();
    }

    public function test_me_returns_current_organization_with_role(): void
    {
        $user = User::factory()->withOrganization(role: 'admin')->create();

        $this->actingAs($user)->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.current_organization.role', 'admin');
    }

    public function test_user_without_organization_is_forbidden(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/api/system/status')->assertForbidden();
    }

    public function test_logout_ends_session(): void
    {
        $user = User::factory()->withOrganization()->create();

        $this->actingAs($user, 'web')->withHeaders($this->spaHeaders())
            ->postJson('/api/auth/logout')
            ->assertNoContent();

        $this->assertGuest('web');
        $this->assertDatabaseHas('activity_logs', ['event' => 'auth.logout', 'actor_id' => $user->id]);
    }

    public function test_login_email_is_case_insensitive(): void
    {
        User::factory()->withOrganization()->create(['email' => 'owner@sissa.test']);

        $this->withHeaders($this->spaHeaders())
            ->postJson('/api/auth/login', ['email' => '  Owner@Sissa.TEST ', 'password' => 'password'])
            ->assertOk();
    }

    public function test_per_email_limit_applies_even_when_ip_changes(): void
    {
        User::factory()->withOrganization()->create(['email' => 'owner@sissa.test']);

        for ($i = 0; $i < 10; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"])
                ->postJson('/api/auth/login', ['email' => 'owner@sissa.test', 'password' => 'errada']);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])
            ->postJson('/api/auth/login', ['email' => 'owner@sissa.test', 'password' => 'password'])
            ->assertStatus(429);
    }

    public function test_failed_login_activity_is_not_broadcast(): void
    {
        $user = User::factory()->withOrganization()->create(['email' => 'owner@sissa.test']);
        app(ActivityLogger::class)->log('auth.login_failed', $user->current_organization_id);

        $event = new ActivityLogged(ActivityLog::query()->where('event', 'auth.login_failed')->sole());
        $this->assertFalse($event->broadcastWhen());
    }
}
