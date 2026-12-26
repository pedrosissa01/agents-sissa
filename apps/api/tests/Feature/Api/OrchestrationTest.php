<?php

namespace Tests\Feature\Api;

use App\Models\Agent;
use App\Models\Approval;
use App\Models\Command;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Models\Workflow;
use App\Services\TaskService;
use Database\Seeders\AgentSeeder;
use Database\Seeders\WorkflowSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class OrchestrationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $owner;

    private Project $project;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->org = Organization::factory()->create();
        (new AgentSeeder)->seedFor($this->org);
        (new WorkflowSeeder)->seedFor($this->org);
        $this->owner = User::factory()->withOrganization($this->org)->create();
        $this->project = Project::factory()->create(['organization_id' => $this->org->id, 'slug' => 'acme', 'key' => 'ACM']);
        $this->project->agents()->attach(Agent::query()->where('organization_id', $this->org->id)->whereIn('slug', ['atlas', 'axis', 'back', 'front', 'sentinel', 'titan'])->pluck('id'));
        $this->token = $this->actingAs($this->owner)->postJson('/api/mcp-tokens', ['name' => 'cc'])->json('data.plain_text_token');
    }

    private function mcp(): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', "Bearer {$this->token}");
    }

    private function human(): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders(['Authorization' => ''])->actingAs($this->owner);
    }

    private function newCommand(): string
    {
        return $this->human()->postJson('/api/commands', ['project_id' => $this->project->id, 'request' => 'Atlas, organize o lançamento da Acme'])
            ->assertCreated()->assertJsonPath('data.status', 'awaiting_plan')->json('data.id');
    }

    private function plan(): array
    {
        return [
            ['key' => 'spec', 'title' => 'Especificar', 'agent' => 'axis'],
            ['key' => 'back', 'title' => 'APIs', 'agent' => 'back', 'depends_on' => ['spec'], 'max_attempts' => 2],
            ['key' => 'front', 'title' => 'Interface', 'agent' => 'front', 'depends_on' => ['spec']],
            ['key' => 'ok', 'title' => 'Aprovar lançamento', 'requires_approval' => true, 'depends_on' => ['back', 'front']],
        ];
    }

    public function test_atlas_plans_and_steps_become_tasks_with_dependencies(): void
    {
        $id = $this->newCommand();
        $this->mcp()->getJson('/api/mcp/commands')->assertJsonPath('data.0.needs', 'create_plan');

        $this->mcp()->postJson("/api/mcp/commands/{$id}/plan", ['agent' => 'atlas', 'summary' => 'Plano', 'steps' => $this->plan()])
            ->assertOk()->assertJsonPath('data.status', 'running')->assertJsonCount(4, 'data.steps');

        $back = Task::query()->where('step_key', 'back')->sole();
        $this->assertSame(['spec'], $back->dependencies()->pluck('step_key')->all());
        $this->assertSame('checkpoint', Task::query()->where('step_key', 'ok')->sole()->kind);
        $this->human()->getJson("/api/commands/{$id}")->assertJsonPath('data.progress.total', 4);
    }

    public function test_plan_validation_rejects_cycles_unlinked_agents_and_low_autonomy(): void
    {
        $id = $this->newCommand();
        $cycle = [['key' => 'a', 'title' => 'A', 'depends_on' => ['b']], ['key' => 'b', 'title' => 'B', 'depends_on' => ['a']]];
        $this->mcp()->postJson("/api/mcp/commands/{$id}/plan", ['agent' => 'atlas', 'steps' => $cycle])->assertUnprocessable();
        $this->mcp()->postJson("/api/mcp/commands/{$id}/plan", ['agent' => 'atlas', 'steps' => [['key' => 'x', 'title' => 'X', 'agent' => 'echo']]])
            ->assertUnprocessable()->assertJsonPath('message', fn ($m) => str_contains($m, 'não está vinculado'));
        $this->mcp()->postJson("/api/mcp/commands/{$id}/plan", ['agent' => 'back', 'steps' => [['key' => 'x', 'title' => 'X']]])->assertForbidden();
        $tooMany = array_map(fn ($i) => ['key' => "s{$i}", 'title' => "S{$i}"], range(1, 21));
        $this->mcp()->postJson("/api/mcp/commands/{$id}/plan", ['agent' => 'atlas', 'steps' => $tooMany])->assertUnprocessable();
        $this->assertSame(0, Task::query()->count());
    }

    public function test_full_lifecycle_with_parallel_limit_retry_checkpoint_and_report(): void
    {
        $id = $this->newCommand();
        Command::query()->whereKey($id)->update(['max_parallel' => 1]);
        $this->mcp()->postJson("/api/mcp/commands/{$id}/plan", ['agent' => 'atlas', 'steps' => $this->plan()])->assertOk();
        $spec = Task::query()->where('step_key', 'spec')->sole()->identifier();
        $back = Task::query()->where('step_key', 'back')->sole()->identifier();
        $front = Task::query()->where('step_key', 'front')->sole()->identifier();

        // Dependência aberta bloqueia o início; checkpoint não é assumível.
        $this->mcp()->postJson("/api/mcp/tasks/{$back}/claim", ['agent' => 'back'])->assertUnprocessable();
        $this->mcp()->postJson('/api/mcp/tasks/'.Task::query()->where('step_key', 'ok')->sole()->identifier().'/claim', ['agent' => 'atlas'])->assertStatus(409);

        $this->mcp()->postJson("/api/mcp/tasks/{$spec}/claim", ['agent' => 'axis'])->assertOk();
        $this->human()->patchJson("/api/tasks/{$spec}", ['status' => 'done'])->assertOk();

        // max_parallel = 1
        $this->mcp()->postJson("/api/mcp/tasks/{$back}/claim", ['agent' => 'back'])->assertOk();
        $this->mcp()->postJson("/api/mcp/tasks/{$front}/claim", ['agent' => 'front'])->assertStatus(409);

        // Tentativas: 1ª falha volta para pending; 2ª falha é definitiva — aqui a 2ª dá certo.
        $this->mcp()->postJson("/api/mcp/tasks/{$back}/fail", ['agent' => 'back', 'reason' => 'erro transitório'])->assertOk()->assertJsonPath('data.status', 'pending');
        $this->mcp()->postJson("/api/mcp/tasks/{$back}/claim", ['agent' => 'back'])->assertOk();
        $this->human()->patchJson("/api/tasks/{$back}", ['status' => 'done'])->assertOk();
        $this->mcp()->postJson("/api/mcp/tasks/{$front}/claim", ['agent' => 'front'])->assertOk();
        $this->human()->patchJson("/api/tasks/{$front}", ['status' => 'done'])->assertOk();

        // Checkpoint liberado → aprovação humana criada e, ao aprovar, etapa concluída.
        $approval = Approval::query()->sole();
        $this->assertStringStartsWith('Checkpoint:', $approval->title);
        $this->mcp()->postJson("/api/mcp/commands/{$id}/complete", ['agent' => 'atlas', 'report' => 'x'])->assertStatus(409);
        $this->human()->postJson("/api/approvals/{$approval->id}/resolve", ['decision' => 'approved'])->assertOk();

        $this->assertSame('awaiting_report', Command::query()->findOrFail($id)->status);
        $this->mcp()->getJson('/api/mcp/commands')->assertJsonPath('data.0.needs', 'complete_command');
        $this->mcp()->postJson("/api/mcp/commands/{$id}/complete", ['agent' => 'atlas', 'report' => '# Lançamento pronto'])->assertOk()->assertJsonPath('data.status', 'completed');
    }

    public function test_timeout_fails_running_step(): void
    {
        $id = $this->newCommand();
        $steps = [['key' => 'a', 'title' => 'A', 'agent' => 'back', 'timeout_minutes' => 10]];
        $this->mcp()->postJson("/api/mcp/commands/{$id}/plan", ['agent' => 'atlas', 'steps' => $steps])->assertOk();
        $task = Task::query()->sole();
        $this->mcp()->postJson("/api/mcp/tasks/{$task->identifier()}/claim", ['agent' => 'back'])->assertOk();

        $this->travel(11)->minutes();
        $this->assertSame(1, app(TaskService::class)->enforceTimeouts());
        $this->assertSame('failed', $task->fresh()->status->value);
        $this->assertSame('failed', Command::query()->findOrFail($id)->status);
    }

    public function test_workflow_template_runs_as_planned_command_and_cancel(): void
    {
        $workflow = Workflow::query()->where('organization_id', $this->org->id)->where('name', 'Desenvolvimento de funcionalidade')->sole();
        $command = $this->human()->postJson("/api/workflows/{$workflow->id}/run", ['project_id' => $this->project->id])
            ->assertOk()->assertJsonPath('data.status', 'running')->assertJsonPath('data.workflow.version', 1)->json('data');
        $this->assertCount(6, $command['steps']);

        $this->human()->postJson("/api/commands/{$command['id']}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->assertTrue(Task::query()->where('command_id', $command['id'])->get()->every(fn ($t) => $t->status->value === 'cancelled'));
    }

    public function test_workflow_editor_validates_and_versions(): void
    {
        $bad = ['name' => 'W', 'steps' => [['key' => 'a', 'title' => 'A', 'depends_on' => ['a']]]];
        $this->human()->postJson('/api/workflows', $bad)->assertUnprocessable();

        $id = $this->human()->postJson('/api/workflows', ['name' => 'W', 'steps' => [['key' => 'a', 'title' => 'A', 'agent' => 'back']]])->assertCreated()->json('data.id');
        $this->human()->putJson("/api/workflows/{$id}", ['name' => 'W2', 'steps' => [['key' => 'a', 'title' => 'A']]])->assertOk()->assertJsonPath('data.version', 2);

        $member = User::factory()->withOrganization($this->org, 'member')->create();
        $this->actingAs($member)->postJson('/api/workflows', ['name' => 'X', 'steps' => [['key' => 'a', 'title' => 'A']]])->assertForbidden();
    }

    public function test_commands_of_other_users_are_invisible_to_token(): void
    {
        $member = User::factory()->withOrganization($this->org, 'member')->create();
        $id = $this->actingAs($member)->postJson('/api/commands', ['project_id' => $this->project->id, 'request' => 'Pedido privado do membro'])->json('data.id');

        $this->mcp()->getJson('/api/mcp/commands')->assertJsonCount(0, 'data');
        $this->mcp()->getJson("/api/mcp/commands/{$id}")->assertNotFound();
    }

    private function plannedSingle(array $step = []): Task
    {
        $id = $this->newCommand();
        $this->mcp()->postJson("/api/mcp/commands/{$id}/plan", ['agent' => 'atlas', 'steps' => [['key' => 'a', 'title' => 'A', 'agent' => 'back', ...$step]]])->assertOk();

        return Task::query()->where('command_id', $id)->sole();
    }

    public function test_agents_cannot_reopen_or_move_tasks_out_of_human_states(): void
    {
        $task = $this->plannedSingle();
        $ref = $task->identifier();
        $this->mcp()->postJson("/api/mcp/tasks/{$ref}/claim", ['agent' => 'back'])->assertOk();
        $this->mcp()->postJson("/api/mcp/tasks/{$ref}/complete", ['agent' => 'back', 'result' => 'ok'])->assertOk();

        // Em revisão: agente não volta a executar nem falha a tarefa.
        $this->mcp()->postJson("/api/mcp/tasks/{$ref}/claim", ['agent' => 'back'])->assertStatus(409);
        $this->mcp()->putJson("/api/mcp/tasks/{$ref}/status", ['agent' => 'back', 'status' => 'blocked'])->assertStatus(409);

        $this->human()->patchJson("/api/tasks/{$ref}", ['status' => 'done'])->assertOk();
        $this->mcp()->postJson("/api/mcp/tasks/{$ref}/fail", ['agent' => 'back', 'reason' => 'x'])->assertStatus(409);
        $this->mcp()->putJson("/api/mcp/tasks/{$ref}/status", ['agent' => 'back', 'status' => 'planning'])->assertStatus(409);
        $this->assertSame('done', $task->fresh()->status->value);
    }

    public function test_running_only_through_claim(): void
    {
        $task = $this->plannedSingle();
        $this->mcp()->putJson("/api/mcp/tasks/{$task->identifier()}/status", ['agent' => 'back', 'status' => 'running'])->assertUnprocessable();
        $this->assertSame(0, $task->fresh()->attempts);
    }

    public function test_timeout_retry_gets_a_fresh_window(): void
    {
        $task = $this->plannedSingle(['timeout_minutes' => 10, 'max_attempts' => 2]);
        $ref = $task->identifier();
        $this->mcp()->postJson("/api/mcp/tasks/{$ref}/claim", ['agent' => 'back'])->assertOk();
        $this->travel(11)->minutes();
        app(TaskService::class)->enforceTimeouts();
        $this->assertSame('pending', $task->fresh()->status->value);

        $this->mcp()->postJson("/api/mcp/tasks/{$ref}/claim", ['agent' => 'back'])->assertOk();
        $this->assertSame(0, app(TaskService::class)->enforceTimeouts());
        $this->assertSame('running', $task->fresh()->status->value);
    }

    public function test_checkpoint_cannot_be_completed_by_task_edit_and_member_cannot_cancel_others_command(): void
    {
        $id = $this->newCommand();
        $this->mcp()->postJson("/api/mcp/commands/{$id}/plan", ['agent' => 'atlas', 'steps' => [['key' => 'ok', 'title' => 'OK', 'requires_approval' => true]]])->assertOk();
        $checkpoint = Task::query()->where('command_id', $id)->sole();
        $this->assertSame('awaiting_approval', $checkpoint->fresh()->status->value);

        $member = User::factory()->withOrganization($this->org, 'member')->create();
        $this->actingAs($member)->patchJson("/api/tasks/{$checkpoint->id}", ['status' => 'done'])->assertUnprocessable();
        $this->actingAs($member)->postJson("/api/commands/{$id}/cancel")->assertForbidden();
        // Agente não anexa aprovação própria a um checkpoint.
        $this->mcp()->postJson('/api/mcp/approvals', ['agent' => 'atlas', 'action' => 'other', 'title' => 'x', 'justification' => 'x', 'task' => $checkpoint->identifier()])->assertUnprocessable();
    }

    public function test_changes_requested_on_checkpoint_creates_a_new_approval(): void
    {
        $id = $this->newCommand();
        $this->mcp()->postJson("/api/mcp/commands/{$id}/plan", ['agent' => 'atlas', 'steps' => [['key' => 'ok', 'title' => 'OK', 'requires_approval' => true]]])->assertOk();
        $first = Approval::query()->sole();

        $this->human()->postJson("/api/approvals/{$first->id}/resolve", ['decision' => 'changes_requested', 'note' => 'revise'])->assertOk();

        $this->assertSame(2, Approval::query()->count());
        $this->assertSame('pending', Approval::query()->whereKeyNot($first->id)->sole()->status->value);
    }

    public function test_usage_without_days_defaults_to_30(): void
    {
        $this->human()->getJson('/api/usage')->assertOk()->assertJsonPath('data.period_days', 30);
    }
}
