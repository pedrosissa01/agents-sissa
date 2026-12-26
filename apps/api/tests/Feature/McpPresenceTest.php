<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\User;
use App\Services\McpPresence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class McpPresenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_status_reflects_real_token_usage_and_syncs_agents(): void
    {
        $owner = User::factory()->withOrganization()->create();
        $orgId = $owner->current_organization_id;
        $front = Agent::factory()->create(['organization_id' => $orgId]);
        $back = Agent::factory()->create(['organization_id' => $orgId]);
        $presence = app(McpPresence::class);

        $this->assertSame('not_configured', $presence->integrationStatus($orgId)['status']);

        $plain = $this->actingAs($owner)->postJson('/api/mcp-tokens', ['name' => 'cc', 'agent_ids' => [$front->id]])->json('data.plain_text_token');
        $this->assertSame('disconnected', $presence->integrationStatus($orgId)['status']);

        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', "Bearer {$plain}")->getJson('/api/mcp/whoami')->assertOk();
        $this->assertSame('connected', $presence->integrationStatus($orgId)['status']);

        $presence->sync($orgId);
        $this->assertSame('available', $front->fresh()->status->value);
        $this->assertSame('offline', $back->fresh()->status->value);

        $this->travel(McpPresence::ACTIVE_WINDOW_MINUTES + 1)->minutes();
        $presence->sync($orgId);
        $this->assertSame('offline', $front->fresh()->status->value);
        $this->assertSame('disconnected', $presence->integrationStatus($orgId)['status']);
    }
}
