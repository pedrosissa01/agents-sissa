<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SystemStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_requires_authentication(): void
    {
        $this->getJson('/api/system/status')->assertUnauthorized();
    }

    public function test_returns_real_checks_and_never_claims_unimplemented_integrations_are_connected(): void
    {
        $user = User::factory()->withOrganization()->create();

        $response = $this->actingAs($user)->getJson('/api/system/status')->assertOk()
            ->assertJsonStructure(['data' => [
                'status', 'checked_at', 'kill_switch' => ['active'],
                'services' => [['key', 'label', 'status', 'detail', 'latency_ms']],
                'integrations' => [['key', 'label', 'status', 'detail', 'available_from_phase']],
            ]]);

        $services = collect($response->json('data.services'))->keyBy('key');
        $this->assertSame('ok', $services['database']['status']);

        foreach ($response->json('data.integrations') as $integration) {
            $this->assertNotSame('connected', $integration['status'], $integration['key']);
        }
    }
}
