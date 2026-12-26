<?php

namespace Tests\Feature\Api;

use App\Models\Agent;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AgentManagementTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $override = []): array
    {
        return [
            'name' => 'Lumen',
            'role_title' => 'Pesquisa',
            'description' => 'Agente personalizado',
            'specialties' => ['Pesquisa'],
            'autonomy_level' => 1,
            'system_prompt' => 'Você é Lumen.',
            ...$override,
        ];
    }

    public function test_admin_creates_custom_agent_with_first_version(): void
    {
        $admin = User::factory()->withOrganization(role: 'admin')->create();

        $this->actingAs($admin)->postJson('/api/agents', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.slug', 'lumen')
            ->assertJsonPath('data.status', 'offline')
            ->assertJsonPath('data.current_version.version', 1);
    }

    public function test_member_cannot_create_or_edit_agents(): void
    {
        $member = User::factory()->withOrganization(role: 'member')->create();
        $agent = Agent::factory()->create(['organization_id' => $member->current_organization_id]);

        $this->actingAs($member)->postJson('/api/agents', $this->payload())->assertForbidden();
        $this->actingAs($member)->patchJson("/api/agents/{$agent->id}", ['name' => 'X'])->assertForbidden();
        $this->actingAs($member)->postJson("/api/agents/{$agent->id}/versions", ['system_prompt' => 'x'])->assertForbidden();
    }

    public function test_publish_and_restore_versions_keep_history_immutable(): void
    {
        $owner = User::factory()->withOrganization()->create();
        $id = $this->actingAs($owner)->postJson('/api/agents', $this->payload())->json('data.id');

        $this->actingAs($owner)->postJson("/api/agents/{$id}/versions", ['system_prompt' => 'v2'])
            ->assertOk()->assertJsonPath('data.current_version.version', 2);

        $versions = $this->actingAs($owner)->getJson("/api/agents/{$id}/versions")->assertOk()->json('data');
        $v1 = collect($versions)->firstWhere('version', 1);

        $this->actingAs($owner)->postJson("/api/agents/{$id}/versions/{$v1['id']}/restore")
            ->assertOk()
            ->assertJsonPath('data.current_version.version', 3)
            ->assertJsonPath('data.current_version.system_prompt', 'Você é Lumen.');

        $this->assertCount(3, $this->actingAs($owner)->getJson("/api/agents/{$id}/versions")->json('data'));
    }

    public function test_patch_cannot_change_prompt_directly(): void
    {
        $owner = User::factory()->withOrganization()->create();
        $id = $this->actingAs($owner)->postJson('/api/agents', $this->payload())->json('data.id');

        $this->actingAs($owner)->patchJson("/api/agents/{$id}", ['system_prompt' => 'hack'])->assertUnprocessable();
    }

    public function test_system_agents_cannot_be_deleted_but_custom_can(): void
    {
        $owner = User::factory()->withOrganization()->create();
        $system = Agent::factory()->create(['organization_id' => $owner->current_organization_id, 'is_system' => true]);
        $customId = $this->actingAs($owner)->postJson('/api/agents', $this->payload())->json('data.id');

        $this->actingAs($owner)->deleteJson("/api/agents/{$system->id}")->assertUnprocessable();
        $this->actingAs($owner)->deleteJson("/api/agents/{$customId}")->assertNoContent();
    }

    public function test_cannot_manage_agent_of_other_organization(): void
    {
        $owner = User::factory()->withOrganization()->create();
        $foreign = Agent::factory()->create(['organization_id' => Organization::factory()->create()->id]);

        $this->actingAs($owner)->patchJson("/api/agents/{$foreign->id}", ['name' => 'Outro'])->assertNotFound();
        $this->actingAs($owner)->postJson("/api/agents/{$foreign->id}/versions", ['system_prompt' => 'x'])->assertNotFound();
    }
}
