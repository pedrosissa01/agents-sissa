<?php

namespace Tests\Feature\Api;

use App\Models\Agent;
use App\Models\Organization;
use App\Models\User;
use Database\Seeders\AgentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AgentTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_ten_official_agents_idempotently_with_versioned_prompt(): void
    {
        $org = Organization::factory()->create();
        (new AgentSeeder)->seedFor($org);
        (new AgentSeeder)->seedFor($org);

        $this->assertSame(10, Agent::query()->where('organization_id', $org->id)->count());
        $atlas = Agent::query()->where('organization_id', $org->id)->where('slug', 'atlas')->sole();
        $this->assertSame(1, $atlas->currentVersion?->version);
        $this->assertSame('offline', $atlas->status->value);
    }

    public function test_publish_version_increments_and_switches_current(): void
    {
        $agent = Agent::factory()->create();
        $agent->publishVersion('v1');
        $v2 = $agent->publishVersion('v2');

        $this->assertSame(2, $v2->version);
        $this->assertSame($v2->id, $agent->fresh()->current_version_id);
    }

    public function test_lists_only_current_organization_agents(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        Agent::factory()->create(['organization_id' => $orgA->id, 'name' => 'Alfa']);
        $foreign = Agent::factory()->create(['organization_id' => $orgB->id, 'name' => 'Beta']);
        $user = User::factory()->withOrganization($orgA)->create();

        $this->actingAs($user)->getJson('/api/agents')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Alfa');

        $this->actingAs($user)->getJson("/api/agents/{$foreign->id}")->assertNotFound();
    }
}
