<?php

namespace Tests\Feature\Api;

use App\Models\Agent;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use Database\Seeders\ProjectSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_initial_projects_without_invented_details(): void
    {
        $org = Organization::factory()->create();
        (new ProjectSeeder)->seedFor($org);
        (new ProjectSeeder)->seedFor($org);

        $projects = Project::query()->where('organization_id', $org->id)->get();
        $this->assertSame(['Sissa Studio'], $projects->pluck('name')->sort()->values()->all());
        $this->assertTrue($projects->every(fn (Project $p) => $p->description === null && $p->instructions === null));
    }

    public function test_create_update_project_with_agents_and_instructions(): void
    {
        $owner = User::factory()->withOrganization()->create();
        $front = Agent::factory()->create(['organization_id' => $owner->current_organization_id]);

        $id = $this->actingAs($owner)->postJson('/api/projects', [
            'name' => 'Acme',
            'stack' => ['Laravel', 'Nuxt'],
            'repositories' => [['url' => 'https://github.com/example/acme', 'branch' => 'main']],
            'instructions' => '# Regras',
            'agent_ids' => [$front->id],
        ])->assertCreated()->assertJsonPath('data.slug', 'acme')->assertJsonPath('data.agents.0.id', $front->id)->json('data.id');

        $this->actingAs($owner)->patchJson("/api/projects/{$id}", ['status' => 'paused', 'agent_ids' => []])
            ->assertOk()->assertJsonPath('data.status', 'paused')->assertJsonCount(0, 'data.agents');
    }

    public function test_rejects_unsafe_repository_urls_and_foreign_agents(): void
    {
        $owner = User::factory()->withOrganization()->create();
        $foreign = Agent::factory()->create(['organization_id' => Organization::factory()->create()->id]);

        $this->actingAs($owner)->postJson('/api/projects', [
            'name' => 'X',
            'repositories' => [['url' => 'file:///etc/passwd']],
            'agent_ids' => [$foreign->id],
        ])->assertUnprocessable()->assertJsonValidationErrors(['repositories.0.url', 'agent_ids.0']);
    }

    public function test_projects_are_isolated_per_organization(): void
    {
        $owner = User::factory()->withOrganization()->create();
        $foreign = Project::factory()->create();

        $this->actingAs($owner)->getJson('/api/projects')->assertJsonCount(0, 'data');
        $this->actingAs($owner)->getJson("/api/projects/{$foreign->id}")->assertNotFound();
    }

    public function test_member_can_read_but_not_write(): void
    {
        $member = User::factory()->withOrganization(role: 'member')->create();
        Project::factory()->create(['organization_id' => $member->current_organization_id]);

        $this->actingAs($member)->getJson('/api/projects')->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($member)->postJson('/api/projects', ['name' => 'Y'])->assertForbidden();
    }
}
