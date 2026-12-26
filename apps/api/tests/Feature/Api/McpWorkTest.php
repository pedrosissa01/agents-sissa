<?php

namespace Tests\Feature\Api;

use App\Models\Agent;
use App\Models\Approval;
use App\Models\Artifact;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Notifications\ApprovalRequested;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class McpWorkTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Project $project;

    private Agent $back;

    private Agent $front;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('artifacts');
        $org = Organization::factory()->create();
        $this->owner = User::factory()->withOrganization($org)->create();
        $this->project = Project::factory()->create(['organization_id' => $org->id, 'slug' => 'acme', 'key' => 'ACM']);
        $this->back = Agent::factory()->create(['organization_id' => $org->id, 'name' => 'Back', 'slug' => 'back']);
        $this->front = Agent::factory()->create(['organization_id' => $org->id, 'name' => 'Front', 'slug' => 'front']);
        $this->project->agents()->attach($this->back->id);
        $this->token = $this->actingAs($this->owner)->postJson('/api/mcp-tokens', ['name' => 'cc'])->json('data.plain_text_token');
    }

    private function mcp(): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', "Bearer {$this->token}");
    }

    public function test_agent_task_lifecycle_ends_in_human_review(): void
    {
        $id = $this->mcp()->postJson('/api/mcp/tasks', ['agent' => 'back', 'project' => 'acme', 'title' => 'Criar endpoint', 'acceptance_criteria' => ['Retorna 201']])
            ->assertCreated()->assertJsonPath('data.identifier', 'ACM-1')->json('data.id');

        $this->mcp()->postJson('/api/mcp/tasks/ACM-1/claim', ['agent' => 'back'])->assertOk()->assertJsonPath('data.status', 'running');
        $this->mcp()->postJson('/api/mcp/tasks/ACM-1/comments', ['agent' => 'back', 'body' => 'metade', 'progress' => 50])->assertCreated();
        $this->mcp()->postJson('/api/mcp/tasks/ACM-1/complete', ['agent' => 'back', 'result' => 'feito'])->assertOk()->assertJsonPath('data.status', 'in_review');
        // "done" é decisão humana.
        $this->mcp()->putJson('/api/mcp/tasks/ACM-1/status', ['agent' => 'back', 'status' => 'done'])->assertUnprocessable();

        $task = Task::query()->findOrFail($id);
        $this->assertSame('feito', $task->result);
        $this->assertSame('agent', $task->created_by_type->value);
    }

    public function test_agent_not_linked_to_project_cannot_act(): void
    {
        $this->mcp()->postJson('/api/mcp/tasks', ['agent' => 'front', 'project' => 'acme', 'title' => 'X'])->assertForbidden();
        $this->mcp()->postJson('/api/mcp/tasks', ['agent' => 'back', 'project' => 'acme', 'title' => 'X'])->assertCreated();
        $this->mcp()->postJson('/api/mcp/tasks/ACM-1/claim', ['agent' => 'front'])->assertForbidden();
    }

    public function test_status_changes_require_assignee_or_collaborator(): void
    {
        $other = Agent::factory()->create(['organization_id' => $this->project->organization_id, 'slug' => 'axis']);
        $this->project->agents()->attach($other->id);
        $this->mcp()->postJson('/api/mcp/tasks', ['agent' => 'back', 'project' => 'acme', 'title' => 'X', 'assignee' => 'back'])->assertCreated();

        $this->mcp()->putJson('/api/mcp/tasks/ACM-1/status', ['agent' => 'axis', 'status' => 'blocked'])->assertForbidden();
        $this->mcp()->postJson('/api/mcp/tasks/ACM-1/claim', ['agent' => 'axis'])->assertStatus(409);
    }

    public function test_approval_flow_is_bound_to_exact_payload_and_single_use(): void
    {
        Notification::fake();
        $this->mcp()->postJson('/api/mcp/tasks', ['agent' => 'back', 'project' => 'acme', 'title' => 'Deploy', 'assignee' => 'back'])->assertCreated();

        $approvalId = $this->mcp()->postJson('/api/mcp/approvals', [
            'agent' => 'back', 'action' => 'deploy', 'title' => 'Deploy v2', 'justification' => 'Release',
            'task' => 'ACM-1', 'payload' => ['env' => 'production', 'version' => '2.0.0'],
        ])->assertCreated()->assertJsonPath('data.status', 'pending')->json('data.id');

        Notification::assertSentTo($this->owner, ApprovalRequested::class);
        $this->assertSame('awaiting_approval', Task::query()->sole()->status->value);

        // Ainda pendente → não pode consumir.
        $this->mcp()->postJson("/api/mcp/approvals/{$approvalId}/consume", ['agent' => 'back', 'payload' => ['version' => '2.0.0', 'env' => 'production']])->assertStatus(409);

        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => ''])->actingAs($this->owner)->postJson("/api/approvals/{$approvalId}/resolve", ['decision' => 'approved'])
            ->assertOk()->assertJsonPath('data.status', 'approved');
        $this->assertSame('pending', Task::query()->sole()->status->value);

        // Payload diferente → recusado. Mesmo payload (ordem de chaves irrelevante) → autorizado uma única vez.
        $this->mcp()->postJson("/api/mcp/approvals/{$approvalId}/consume", ['agent' => 'back', 'payload' => ['env' => 'production', 'version' => '3.0.0']])->assertStatus(409);
        $this->mcp()->postJson("/api/mcp/approvals/{$approvalId}/consume", ['agent' => 'back', 'payload' => ['version' => '2.0.0', 'env' => 'production']])
            ->assertOk()->assertJsonPath('data.authorized', true);
        $this->mcp()->postJson("/api/mcp/approvals/{$approvalId}/consume", ['agent' => 'back', 'payload' => ['version' => '2.0.0', 'env' => 'production']])->assertStatus(409);
    }

    public function test_only_admins_resolve_and_rejection_requires_note(): void
    {
        $approval = $this->mcp()->postJson('/api/mcp/approvals', ['agent' => 'back', 'action' => 'send_email', 'title' => 'E-mail', 'justification' => 'x'])->json('data.id');
        $member = User::factory()->withOrganization(Organization::query()->findOrFail($this->project->organization_id), 'member')->create();

        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => ''])->actingAs($member)->postJson("/api/approvals/{$approval}/resolve", ['decision' => 'approved'])->assertForbidden();
        $this->actingAs($this->owner)->postJson("/api/approvals/{$approval}/resolve", ['decision' => 'rejected'])->assertUnprocessable();
        $this->actingAs($this->owner)->postJson("/api/approvals/{$approval}/resolve", ['decision' => 'rejected', 'note' => 'Não agora'])->assertOk();
        $this->actingAs($this->owner)->postJson("/api/approvals/{$approval}/resolve", ['decision' => 'approved'])->assertStatus(409);
    }

    public function test_expired_approval_cannot_be_used(): void
    {
        $id = $this->mcp()->postJson('/api/mcp/approvals', ['agent' => 'back', 'action' => 'deploy', 'title' => 'D', 'justification' => 'x', 'expires_in_minutes' => 5])->json('data.id');
        $this->travel(6)->minutes();
        $this->assertSame('expired', Approval::query()->findOrFail($id)->effectiveStatus()->value);
        $this->actingAs($this->owner)->postJson("/api/approvals/{$id}/resolve", ['decision' => 'approved'])->assertStatus(409);
    }

    public function test_artifacts_are_stored_safely_and_access_controlled(): void
    {
        $this->mcp()->postJson('/api/mcp/tasks', ['agent' => 'back', 'project' => 'acme', 'title' => 'Relatório'])->assertCreated();
        $art = $this->mcp()->postJson('/api/mcp/artifacts', ['agent' => 'back', 'name' => '../../etc/passwd', 'content' => "# Relatório\nok", 'mime_type' => 'text/markdown', 'task' => 'ACM-1'])
            ->assertCreated()->json('data');

        $this->assertSame('passwd', $art['name']);
        $stored = Artifact::query()->sole();
        $this->assertStringStartsWith($this->project->organization_id.'/', $stored->path);
        $this->assertStringNotContainsString('..', $stored->path);

        $this->mcp()->getJson("/api/mcp/artifacts/{$art['id']}")->assertOk()->assertJsonPath('data.content', "# Relatório\nok");

        $this->app['auth']->forgetGuards();
        $res = $this->withHeaders(['Authorization' => ''])->actingAs($this->owner)->get("/api/artifacts/{$art['id']}/download");
        $res->assertOk();
        $this->assertStringContainsString('attachment', (string) $res->headers->get('content-disposition'));

        $outsider = User::factory()->withOrganization()->create();
        $this->actingAs($outsider)->get("/api/artifacts/{$art['id']}/download")->assertNotFound();
    }

    public function test_chat_attachment_is_private_to_participants(): void
    {
        $conv = $this->actingAs($this->owner)->postJson("/api/conversations/direct/{$this->back->id}")->json('data.id');
        $msg = $this->actingAs($this->owner)->post("/api/conversations/{$conv}/attachments", ['file' => UploadedFile::fake()->createWithContent('spec.md', '# Spec')], ['Accept' => 'application/json'])
            ->assertCreated()->json('data');

        $this->assertSame('📎 spec.md', $msg['body']);
        $artifactId = $msg['attachments'][0]['id'];

        $member = User::factory()->withOrganization(Organization::query()->findOrFail($this->project->organization_id), 'member')->create();
        $this->actingAs($member)->get("/api/artifacts/{$artifactId}/download")->assertNotFound();
        $this->actingAs($member)->getJson('/api/artifacts')->assertJsonCount(0, 'data');

        // O Claude Code do dono lê o anexo da própria conversa.
        $this->mcp()->getJson("/api/mcp/artifacts/{$artifactId}")->assertOk()->assertJsonPath('data.content', '# Spec');
    }
}
