<?php

namespace Tests\Feature\Api;

use App\Models\Agent;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaskTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Project $project;

    private Agent $back;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->withOrganization(role: 'member')->create();
        $orgId = $this->user->current_organization_id;
        $this->project = Project::factory()->create(['organization_id' => $orgId, 'name' => 'Acme', 'key' => 'ACM']);
        $this->back = Agent::factory()->create(['organization_id' => $orgId, 'name' => 'Back', 'slug' => 'back']);
        $this->project->agents()->attach($this->back->id);
    }

    private function create(array $data = []): array
    {
        return $this->actingAs($this->user)->postJson('/api/tasks', ['project_id' => $this->project->id, 'title' => 'Tarefa', ...$data])
            ->assertCreated()->json('data');
    }

    public function test_sequential_identifiers_and_lookup_by_identifier(): void
    {
        $a = $this->create(['title' => 'A']);
        $b = $this->create(['title' => 'B']);

        $this->assertSame(['ACM-1', 'ACM-2'], [$a['identifier'], $b['identifier']]);
        $this->actingAs($this->user)->getJson('/api/tasks/ACM-2')->assertOk()->assertJsonPath('data.title', 'B');
    }

    public function test_history_records_field_changes_and_status_side_effects(): void
    {
        $t = $this->create(['assignee_agent_id' => $this->back->id]);

        $this->actingAs($this->user)->patchJson("/api/tasks/{$t['id']}", ['status' => 'running', 'priority' => 'high'])->assertOk();
        $task = $this->actingAs($this->user)->patchJson("/api/tasks/{$t['id']}", ['status' => 'done'])->assertOk()->json('data');

        $fields = collect($task['events'])->pluck('field');
        $this->assertTrue($fields->contains('status') && $fields->contains('priority') && $fields->contains('created'));
        $this->assertNotNull($task['started_at']);
        $this->assertNotNull($task['completed_at']);
        $this->assertSame(100, $task['progress']);
    }

    public function test_assignee_must_be_linked_to_project(): void
    {
        $other = Agent::factory()->create(['organization_id' => $this->user->current_organization_id]);

        $this->actingAs($this->user)->postJson('/api/tasks', ['project_id' => $this->project->id, 'title' => 'X', 'assignee_agent_id' => $other->id])
            ->assertUnprocessable()->assertJsonValidationErrors('assignee_agent_id');
    }

    public function test_dependencies_block_start_and_reject_cycles(): void
    {
        $a = $this->create(['title' => 'A']);
        $b = $this->create(['title' => 'B']);

        $this->actingAs($this->user)->postJson("/api/tasks/{$b['id']}/dependencies", ['depends_on' => 'ACM-1'])->assertOk();
        $this->actingAs($this->user)->postJson("/api/tasks/{$a['id']}/dependencies", ['depends_on' => 'ACM-2'])->assertUnprocessable();

        $this->actingAs($this->user)->patchJson("/api/tasks/{$b['id']}", ['status' => 'running'])
            ->assertUnprocessable()->assertJsonPath('errors.status.0', 'Dependências não concluídas: ACM-1.');

        $this->actingAs($this->user)->patchJson("/api/tasks/{$a['id']}", ['status' => 'done'])->assertOk();
        $this->actingAs($this->user)->patchJson("/api/tasks/{$b['id']}", ['status' => 'running'])->assertOk();
    }

    public function test_subtask_depth_is_limited(): void
    {
        $l1 = $this->create(['title' => 'L1']);
        $l2 = $this->create(['title' => 'L2', 'parent_id' => $l1['id']]);
        $this->create(['title' => 'L3', 'parent_id' => $l2['id']]);
        $l3 = collect($this->actingAs($this->user)->getJson('/api/tasks')->json('data'))->firstWhere('title', 'L3');

        $this->actingAs($this->user)->postJson('/api/tasks', ['project_id' => $this->project->id, 'title' => 'L4', 'parent_id' => $l3['id']])
            ->assertUnprocessable()->assertJsonValidationErrors('parent_id');
    }

    public function test_tasks_are_isolated_per_organization(): void
    {
        $this->create();
        $outsider = User::factory()->withOrganization(Organization::factory()->create())->create();

        $this->actingAs($outsider)->getJson('/api/tasks')->assertJsonCount(0, 'data');
        $this->actingAs($outsider)->getJson('/api/tasks/ACM-1')->assertNotFound();
        $this->actingAs($outsider)->postJson('/api/tasks', ['project_id' => $this->project->id, 'title' => 'X'])->assertUnprocessable();
    }

    public function test_member_cannot_delete_but_can_comment(): void
    {
        $t = $this->create();
        $this->actingAs($this->user)->postJson("/api/tasks/{$t['id']}/comments", ['body' => 'olá'])->assertOk()->assertJsonPath('data.comments.0.body', 'olá');
        $this->actingAs($this->user)->deleteJson("/api/tasks/{$t['id']}")->assertForbidden();
    }
}
