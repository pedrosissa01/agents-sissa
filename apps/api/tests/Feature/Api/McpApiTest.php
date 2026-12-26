<?php

namespace Tests\Feature\Api;

use App\Enums\AgentStatus;
use App\Models\Agent;
use App\Models\Message;
use App\Models\MessageDelivery;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Project;
use App\Models\User;
use App\Services\KillSwitch;
use App\Services\McpPresence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class McpApiTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $owner;

    private Agent $atlas;

    private Agent $front;

    private Agent $back;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = Organization::factory()->create();
        $this->owner = User::factory()->withOrganization($this->org)->create();
        $this->atlas = $this->agent('Atlas');
        $this->front = $this->agent('Front');
        $this->back = $this->agent('Back');
    }

    private function agent(string $name, ?Organization $org = null): Agent
    {
        $agent = Agent::factory()->create(['organization_id' => ($org ?? $this->org)->id, 'name' => $name, 'slug' => strtolower($name)]);
        $agent->publishVersion("Você é {$name}.");

        return $agent;
    }

    /** @param array<int, string>|null $agentIds */
    private function token(?array $agentIds = null): string
    {
        return $this->actingAs($this->owner)
            ->postJson('/api/mcp-tokens', ['name' => 'Claude Code', 'agent_ids' => $agentIds])
            ->assertCreated()->json('data.plain_text_token');
    }

    private function mcp(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', "Bearer {$token}");
    }

    private function directWith(Agent $agent, string $body): string
    {
        $id = $this->actingAs($this->owner)->postJson("/api/conversations/direct/{$agent->id}")->json('data.id');
        $this->actingAs($this->owner)->postJson("/api/conversations/{$id}/messages", ['body' => $body])->assertCreated();

        return $id;
    }

    public function test_only_admins_create_tokens_and_plain_token_is_shown_once(): void
    {
        $member = User::factory()->withOrganization($this->org, 'member')->create();
        $this->actingAs($member)->postJson('/api/mcp-tokens', ['name' => 'x'])->assertForbidden();

        $this->token();
        $this->actingAs($this->owner)->getJson('/api/mcp-tokens')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonMissingPath('data.0.plain_text_token')
            ->assertJsonMissingPath('data.0.token');
    }

    public function test_mcp_token_cannot_use_regular_api_and_session_cannot_use_mcp(): void
    {
        $token = $this->token();

        $this->mcp($token)->getJson('/api/conversations')->assertForbidden();
        $this->mcp($token)->getJson('/api/mcp/whoami')->assertOk()->assertJsonCount(3, 'data.agents');

        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => ''])->actingAs($this->owner)->getJson('/api/mcp/whoami')->assertForbidden();
    }

    public function test_revoked_token_stops_working(): void
    {
        $token = $this->token();
        $id = (int) explode('|', $token)[0];
        $this->actingAs($this->owner)->deleteJson("/api/mcp-tokens/{$id}")->assertNoContent();

        $this->mcp($token)->getJson('/api/mcp/whoami')->assertUnauthorized();
    }

    public function test_direct_message_creates_delivery_and_reply_flow_updates_state(): void
    {
        $conversationId = $this->directWith($this->front, 'Front, revise o checkout');
        $token = $this->token();

        $inbox = $this->mcp($token)->getJson('/api/mcp/inbox')->assertOk()->json('data');
        $this->assertCount(1, $inbox);
        $this->assertSame('front', $inbox[0]['agent']['slug']);
        $deliveryId = $inbox[0]['delivery_id'];

        $this->mcp($token)->postJson("/api/mcp/deliveries/{$deliveryId}/claim")->assertOk()->assertJsonPath('data.status', 'claimed');
        $this->assertSame('working', $this->front->fresh()->status->value);
        $this->mcp($token)->getJson('/api/mcp/inbox')->assertJsonCount(0, 'data');

        $this->mcp($token)->postJson("/api/mcp/deliveries/{$deliveryId}/reply", ['body' => 'Revisado!'])
            ->assertCreated()->assertJsonPath('data.sender.type', 'agent')->assertJsonPath('data.sender.name', 'Front');

        $this->assertSame('replied', MessageDelivery::find($deliveryId)->status->value);
        $this->assertSame('available', $this->front->fresh()->status->value);
        $this->mcp($token)->postJson("/api/mcp/deliveries/{$deliveryId}/reply", ['body' => 'de novo'])->assertStatus(409);

        $messages = $this->actingAs($this->owner)->getJson("/api/conversations/{$conversationId}/messages")->json('data');
        $this->assertSame('Revisado!', end($messages)['body']);
        $this->assertSame('replied', $messages[0]['deliveries'][0]['status']);
    }

    public function test_group_routing_mentions_atlas_fallback_and_delegation_depth(): void
    {
        $id = $this->actingAs($this->owner)->postJson('/api/conversations/groups', [
            'title' => 'G', 'agent_ids' => [$this->atlas->id, $this->front->id, $this->back->id],
        ])->json('data.id');

        // Sem menção → Atlas.
        $this->actingAs($this->owner)->postJson("/api/conversations/{$id}/messages", ['body' => 'Organizem o lançamento'])->assertCreated();
        $token = $this->token();
        $inbox = $this->mcp($token)->getJson('/api/mcp/inbox')->json('data');
        $this->assertSame(['atlas'], array_column(array_column($inbox, 'agent'), 'slug'));

        // Atlas delega mencionando Front e Back → novas entregas com profundidade 1.
        $this->mcp($token)->postJson("/api/mcp/deliveries/{$inbox[0]['delivery_id']}/reply", ['body' => '@Front cuide da UI e @Back das APIs'])->assertCreated();
        $inbox = collect($this->mcp($token)->getJson('/api/mcp/inbox')->json('data'));
        $this->assertEqualsCanonicalizing(['front', 'back'], $inbox->pluck('agent.slug')->all());
        $this->assertSame([1, 1], $inbox->pluck('delegation_depth')->all());
    }

    public function test_token_agent_scope_is_enforced(): void
    {
        $this->directWith($this->front, 'oi front');
        $this->directWith($this->back, 'oi back');
        $token = $this->token([$this->front->id]);

        $inbox = $this->mcp($token)->getJson('/api/mcp/inbox')->json('data');
        $this->assertSame(['front'], array_column(array_column($inbox, 'agent'), 'slug'));

        $backDelivery = MessageDelivery::query()->where('agent_id', $this->back->id)->sole();
        $this->mcp($token)->postJson("/api/mcp/deliveries/{$backDelivery->id}/reply", ['body' => 'x'])->assertNotFound();
        $this->mcp($token)->getJson('/api/mcp/agents/back/context')->assertForbidden();
        $this->mcp($token)->putJson('/api/mcp/agents/back/status', ['status' => 'working'])->assertForbidden();
    }

    public function test_cross_organization_isolation(): void
    {
        $otherOrg = Organization::factory()->create();
        $intruder = User::factory()->withOrganization($otherOrg)->create();
        $foreignAgent = $this->agent('Spy', $otherOrg);
        $this->directWith($this->front, 'segredo');

        $token = $this->actingAs($intruder)->postJson('/api/mcp-tokens', ['name' => 'x'])->json('data.plain_text_token');
        $this->mcp($token)->getJson('/api/mcp/inbox')->assertJsonCount(0, 'data');
        $this->mcp($token)->getJson('/api/mcp/agents/front/context')->assertForbidden();

        $delivery = MessageDelivery::query()->sole();
        $this->mcp($token)->postJson("/api/mcp/deliveries/{$delivery->id}/claim")->assertNotFound();
        $this->mcp($token)->getJson("/api/mcp/conversations/{$delivery->conversation_id}/messages")->assertNotFound();
        $this->assertNotNull($foreignAgent);
    }

    public function test_project_context_requires_agent_link(): void
    {
        $project = Project::factory()->create(['organization_id' => $this->org->id, 'slug' => 'acme', 'instructions' => '# Regras Acme']);
        $project->agents()->attach($this->front->id);
        $token = $this->token();

        $this->mcp($token)->getJson('/api/mcp/projects/acme/context?agent=front')->assertOk()->assertJsonPath('data.instructions', '# Regras Acme');
        $this->mcp($token)->getJson('/api/mcp/projects/acme/context?agent=back')->assertForbidden();
    }

    public function test_kill_switch_blocks_mcp_writes_but_not_reads(): void
    {
        $this->directWith($this->front, 'oi');
        $token = $this->token();
        app(KillSwitch::class)->set($this->org->id, true, $this->owner);

        $delivery = MessageDelivery::query()->sole();
        $this->mcp($token)->getJson('/api/mcp/inbox')->assertOk()->assertJsonCount(1, 'data');
        $this->mcp($token)->postJson("/api/mcp/deliveries/{$delivery->id}/claim")->assertStatus(423);
        $this->mcp($token)->postJson("/api/mcp/deliveries/{$delivery->id}/reply", ['body' => 'x'])->assertStatus(423);
    }

    public function test_expired_claim_returns_to_inbox(): void
    {
        $this->directWith($this->front, 'oi');
        $token = $this->token();
        $delivery = MessageDelivery::query()->sole();
        $this->mcp($token)->postJson("/api/mcp/deliveries/{$delivery->id}/claim")->assertOk();

        $this->travel(MessageDelivery::CLAIM_TTL_MINUTES + 1)->minutes();
        $this->mcp($token)->getJson('/api/mcp/inbox')->assertJsonCount(1, 'data');
    }

    public function test_reply_and_dismiss_revalidate_state_and_respect_other_session_claim(): void
    {
        $this->directWith($this->front, 'oi');
        $tokenA = $this->token();
        $tokenB = $this->token();
        $delivery = MessageDelivery::query()->sole();

        $this->mcp($tokenA)->postJson("/api/mcp/deliveries/{$delivery->id}/claim")->assertOk();
        // Outra sessão não responde nem dispensa uma reivindicação válida.
        $this->mcp($tokenB)->postJson("/api/mcp/deliveries/{$delivery->id}/reply", ['body' => 'B'])->assertStatus(409);
        $this->mcp($tokenB)->postJson("/api/mcp/deliveries/{$delivery->id}/dismiss")->assertStatus(409);

        $this->mcp($tokenA)->postJson("/api/mcp/deliveries/{$delivery->id}/reply", ['body' => 'A'])->assertCreated();
        // Repetição (retry) não duplica a resposta.
        $this->mcp($tokenA)->postJson("/api/mcp/deliveries/{$delivery->id}/reply", ['body' => 'A'])->assertStatus(409);
        $this->mcp($tokenA)->postJson("/api/mcp/deliveries/{$delivery->id}/dismiss")->assertStatus(409);
        $this->assertSame(1, Message::query()->where('sender_type', 'agent')->count());
    }

    public function test_mcp_token_cannot_authorize_broadcast_channels(): void
    {
        $token = $this->token();

        $this->mcp($token)->postJson('/api/broadcasting/auth', ['socket_id' => '1.1', 'channel_name' => "private-App.Models.User.{$this->owner->id}"])
            ->assertForbidden();
    }

    public function test_token_only_serves_conversations_of_its_owner(): void
    {
        $member = User::factory()->withOrganization($this->org, 'member')->create();
        $conv = $this->actingAs($member)->postJson("/api/conversations/direct/{$this->front->id}")->json('data.id');
        $this->actingAs($member)->postJson("/api/conversations/{$conv}/messages", ['body' => 'privado'])->assertCreated();
        $token = $this->token();

        $this->mcp($token)->getJson('/api/mcp/inbox')->assertJsonCount(0, 'data');
        $delivery = MessageDelivery::query()->sole();
        $this->mcp($token)->postJson("/api/mcp/deliveries/{$delivery->id}/claim")->assertNotFound();
        $this->mcp($token)->getJson("/api/mcp/conversations/{$conv}/messages")->assertNotFound();
        $this->mcp($token)->postJson("/api/mcp/conversations/{$conv}/messages", ['agent' => 'front', 'body' => 'x'])->assertNotFound();
    }

    public function test_token_stops_working_when_owner_is_demoted(): void
    {
        $token = $this->token();
        OrganizationMember::query()->where('user_id', $this->owner->id)->update(['role' => 'member']);

        $this->mcp($token)->getJson('/api/mcp/whoami')->assertForbidden();
    }

    public function test_removed_agent_loses_pending_deliveries(): void
    {
        $id = $this->actingAs($this->owner)->postJson('/api/conversations/groups', ['title' => 'G', 'agent_ids' => [$this->front->id, $this->back->id]])->json('data.id');
        $this->actingAs($this->owner)->postJson("/api/conversations/{$id}/messages", ['body' => '@Front faça X'])->assertCreated();
        $delivery = MessageDelivery::query()->sole();

        $this->actingAs($this->owner)->deleteJson("/api/conversations/{$id}/agents/{$this->front->id}")->assertOk();

        $this->assertSame('dismissed', $delivery->fresh()->status->value);
        $this->mcp($this->token())->postJson("/api/mcp/deliveries/{$delivery->id}/reply", ['body' => 'x'])->assertStatus(409);
    }

    public function test_paused_agents_are_human_controlled(): void
    {
        $this->directWith($this->front, 'oi');
        $this->front->transitionTo(AgentStatus::Paused);
        $token = $this->token();

        $this->mcp($token)->getJson('/api/mcp/inbox')->assertJsonCount(0, 'data');
        $this->mcp($token)->putJson('/api/mcp/agents/front/status', ['status' => 'available'])->assertStatus(409);
        $this->mcp($token)->putJson('/api/mcp/agents/back/status', ['status' => 'paused'])->assertUnprocessable();
    }

    public function test_presence_ignores_rejected_requests(): void
    {
        $token = $this->token();
        $this->mcp($token)->getJson('/api/conversations')->assertForbidden();

        $this->assertSame('disconnected', app(McpPresence::class)->integrationStatus($this->org->id)['status']);
    }

    public function test_wait_inbox_returns_pending_immediately_and_times_out_when_empty(): void
    {
        $token = $this->token();
        $started = microtime(true);
        $this->mcp($token)->getJson('/api/mcp/inbox/wait?timeout=1')->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.timed_out', true);
        $this->assertGreaterThanOrEqual(0.9, microtime(true) - $started);

        $this->directWith($this->front, 'oi');
        $started = microtime(true);
        $this->mcp($token)->getJson('/api/mcp/inbox/wait?timeout=10')->assertOk()->assertJsonCount(1, 'data');
        $this->assertLessThan(2, microtime(true) - $started);
    }
}
