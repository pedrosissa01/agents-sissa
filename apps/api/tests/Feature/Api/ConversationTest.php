<?php

namespace Tests\Feature\Api;

use App\Events\MessageCreated;
use App\Models\Agent;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class ConversationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = Organization::factory()->create();
        $this->user = User::factory()->withOrganization($this->org)->create();
    }

    private function agent(string $name, ?Organization $org = null): Agent
    {
        return Agent::factory()->create(['organization_id' => ($org ?? $this->org)->id, 'name' => $name, 'slug' => strtolower($name)]);
    }

    public function test_direct_conversation_is_unique_per_user_and_agent(): void
    {
        $front = $this->agent('Front');

        $first = $this->actingAs($this->user)->postJson("/api/conversations/direct/{$front->id}")->assertOk()->json('data.id');
        $second = $this->actingAs($this->user)->postJson("/api/conversations/direct/{$front->id}")->assertOk()->json('data.id');

        $this->assertSame($first, $second);
        $this->actingAs($this->user)->getJson('/api/conversations')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Front')
            ->assertJsonPath('data.0.type', 'direct');
    }

    public function test_cannot_open_direct_conversation_with_agent_from_other_organization(): void
    {
        $foreign = $this->agent('Intruso', Organization::factory()->create());

        $this->actingAs($this->user)->postJson("/api/conversations/direct/{$foreign->id}")->assertNotFound();
    }

    public function test_create_group_with_agents_and_system_messages(): void
    {
        $front = $this->agent('Front');
        $back = $this->agent('Back');

        $response = $this->actingAs($this->user)->postJson('/api/conversations/groups', [
            'title' => 'Checkout Acme',
            'agent_ids' => [$front->id, $back->id],
        ])->assertOk()
            ->assertJsonPath('data.type', 'group')
            ->assertJsonPath('data.title', 'Checkout Acme')
            ->assertJsonCount(3, 'data.participants');

        $id = $response->json('data.id');
        $bodies = collect($this->actingAs($this->user)->getJson("/api/conversations/{$id}/messages")->json('data'))->pluck('body');
        $this->assertTrue($bodies->contains(fn ($b) => str_contains($b, 'criou o grupo')));
        $this->assertTrue($bodies->contains(fn ($b) => str_contains($b, 'adicionou Front e Back')));
    }

    public function test_group_rejects_agents_from_other_organization(): void
    {
        $foreign = $this->agent('Intruso', Organization::factory()->create());

        $this->actingAs($this->user)->postJson('/api/conversations/groups', [
            'title' => 'X', 'agent_ids' => [$foreign->id],
        ])->assertUnprocessable()->assertJsonValidationErrors('agent_ids.0');
    }

    public function test_add_and_remove_agents_in_group(): void
    {
        $front = $this->agent('Front');
        $sentinel = $this->agent('Sentinel');
        $id = $this->actingAs($this->user)->postJson('/api/conversations/groups', ['title' => 'G', 'agent_ids' => [$front->id]])->json('data.id');

        $this->actingAs($this->user)->postJson("/api/conversations/{$id}/agents", ['agent_ids' => [$sentinel->id, $front->id]])
            ->assertOk()->assertJsonCount(3, 'data.participants');

        $this->actingAs($this->user)->deleteJson("/api/conversations/{$id}/agents/{$front->id}")
            ->assertOk()->assertJsonCount(2, 'data.participants');
    }

    public function test_direct_conversation_cannot_be_managed_like_a_group(): void
    {
        $front = $this->agent('Front');
        $back = $this->agent('Back');
        $id = $this->actingAs($this->user)->postJson("/api/conversations/direct/{$front->id}")->json('data.id');

        $this->actingAs($this->user)->postJson("/api/conversations/{$id}/agents", ['agent_ids' => [$back->id]])->assertForbidden();
    }

    public function test_send_message_parses_mentions_and_broadcasts_to_participants(): void
    {
        Event::fake([MessageCreated::class]);
        $front = $this->agent('Front');
        $back = $this->agent('Back');
        $id = $this->actingAs($this->user)->postJson('/api/conversations/groups', ['title' => 'G', 'agent_ids' => [$front->id, $back->id]])->json('data.id');

        $this->actingAs($this->user)->postJson("/api/conversations/{$id}/messages", [
            'body' => '@Front implemente o checkout e @back prepare os endpoints. email@front.com não conta.',
        ])->assertCreated()
            ->assertJsonPath('data.sender.type', 'user')
            ->assertJsonPath('data.mentions', [$front->id, $back->id]);

        Event::assertDispatched(MessageCreated::class, fn (MessageCreated $e) => $e->userIds === [$this->user->id]);
    }

    public function test_other_user_cannot_read_or_post_in_conversation(): void
    {
        $front = $this->agent('Front');
        $id = $this->actingAs($this->user)->postJson("/api/conversations/direct/{$front->id}")->json('data.id');
        $intruder = User::factory()->withOrganization($this->org, 'member')->create();

        $this->actingAs($intruder)->getJson("/api/conversations/{$id}")->assertForbidden();
        $this->actingAs($intruder)->getJson("/api/conversations/{$id}/messages")->assertForbidden();
        $this->actingAs($intruder)->postJson("/api/conversations/{$id}/messages", ['body' => 'oi'])->assertForbidden();
        $this->actingAs($intruder)->getJson('/api/conversations')->assertJsonCount(0, 'data');
    }

    public function test_reply_must_belong_to_same_conversation(): void
    {
        $front = $this->agent('Front');
        $back = $this->agent('Back');
        $a = $this->actingAs($this->user)->postJson("/api/conversations/direct/{$front->id}")->json('data.id');
        $b = $this->actingAs($this->user)->postJson("/api/conversations/direct/{$back->id}")->json('data.id');
        $msg = $this->actingAs($this->user)->postJson("/api/conversations/{$a}/messages", ['body' => 'oi'])->json('data.id');

        $this->actingAs($this->user)->postJson("/api/conversations/{$b}/messages", ['body' => 'resp', 'reply_to_id' => $msg])
            ->assertUnprocessable();
        $this->actingAs($this->user)->postJson("/api/conversations/{$a}/messages", ['body' => 'resp', 'reply_to_id' => $msg])
            ->assertCreated()->assertJsonPath('data.reply_to.id', $msg);
    }

    public function test_empty_message_is_rejected(): void
    {
        $front = $this->agent('Front');
        $id = $this->actingAs($this->user)->postJson("/api/conversations/direct/{$front->id}")->json('data.id');

        $this->actingAs($this->user)->postJson("/api/conversations/{$id}/messages", ['body' => '   '])->assertUnprocessable();
    }

    public function test_messages_paginate_backwards(): void
    {
        $front = $this->agent('Front');
        $id = $this->actingAs($this->user)->postJson("/api/conversations/direct/{$front->id}")->json('data.id');
        for ($i = 1; $i <= 55; $i++) {
            $this->actingAs($this->user)->postJson("/api/conversations/{$id}/messages", ['body' => "m{$i}"]);
        }

        $page1 = $this->actingAs($this->user)->getJson("/api/conversations/{$id}/messages")->assertJsonPath('meta.has_more', true);
        $this->assertSame('m55', $page1->json('data.49.body'));
        $this->assertSame('m6', $page1->json('data.0.body'));

        $page2 = $this->actingAs($this->user)->getJson("/api/conversations/{$id}/messages?before=".$page1->json('data.0.id'))
            ->assertJsonPath('meta.has_more', false);
        $this->assertSame(['m1', 'm2', 'm3', 'm4', 'm5'], collect($page2->json('data'))->pluck('body')->all());
    }
}
