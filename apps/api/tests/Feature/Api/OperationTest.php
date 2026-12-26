<?php

namespace Tests\Feature\Api;

use App\Models\Agent;
use App\Models\Organization;
use App\Models\ToolExecution;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class OperationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $owner;

    private Agent $front;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = Organization::factory()->create();
        $this->owner = User::factory()->withOrganization($this->org)->create();
        $this->front = Agent::factory()->create(['organization_id' => $this->org->id, 'slug' => 'front', 'name' => 'Front']);
    }

    public function test_mcp_calls_are_recorded_without_payload_and_feed_usage(): void
    {
        $token = $this->actingAs($this->owner)->postJson('/api/mcp-tokens', ['name' => 'cc'])->json('data.plain_text_token');
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', "Bearer {$token}")->getJson('/api/mcp/agents/front/context')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', "Bearer {$token}")->getJson('/api/mcp/agents/inexistente/context')->assertForbidden();

        $rows = ToolExecution::query()->orderBy('created_at')->get();
        $this->assertCount(2, $rows);
        $this->assertSame('agents/*/context', $rows[0]->tool);
        $this->assertSame(403, $rows[1]->status);

        $this->app['auth']->forgetGuards();
        $usage = $this->withHeaders(['Authorization' => ''])->actingAs($this->owner)->getJson('/api/usage?days=7')->assertOk()->json('data');
        $this->assertSame(2, $usage['mcp']['total_calls']);
        $this->assertSame(1, $usage['mcp']['errors']);
        $this->assertCount(7, $usage['mcp']['series']);
        // Nada inventado: tokens, custos e cota aparecem como indisponíveis com motivo.
        $this->assertArrayHasKey('max_quota', $usage['unavailable']);
        $this->assertArrayNotHasKey('tokens', $usage['mcp']);
    }

    public function test_audit_export_is_admin_only_csv(): void
    {
        $res = $this->actingAs($this->owner)->get('/api/activity/export?days=7');
        $res->assertOk();
        $this->assertStringContainsString('text/csv', (string) $res->headers->get('content-type'));
        $this->assertStringStartsWith('data,evento,ator_tipo', $res->streamedContent());

        $member = User::factory()->withOrganization($this->org, 'member')->create();
        $this->actingAs($member)->get('/api/activity/export')->assertForbidden();
    }

    public function test_message_edit_search_and_export(): void
    {
        $conv = $this->actingAs($this->owner)->postJson("/api/conversations/direct/{$this->front->id}")->json('data.id');
        $msg = $this->actingAs($this->owner)->postJson("/api/conversations/{$conv}/messages", ['body' => 'Revisar o fluxo de PIX'])->json('data.id');

        $this->actingAs($this->owner)->patchJson("/api/conversations/{$conv}/messages/{$msg}", ['body' => 'Revisar o fluxo de PIX e boleto'])
            ->assertOk()->assertJsonPath('data.body', 'Revisar o fluxo de PIX e boleto')->assertJsonPath('data.edited_at', fn ($v) => $v !== null);

        $this->actingAs($this->owner)->postJson("/api/conversations/{$conv}/messages", ['body' => 'Boleto também no checkout'])->assertCreated();
        // Dois resultados: o Laravel só acusa lazy loading em coleções com mais de um modelo.
        $this->actingAs($this->owner)->getJson("/api/conversations/{$conv}/search?q=boleto")->assertOk()->assertJsonCount(2, 'data');

        $export = $this->actingAs($this->owner)->get("/api/conversations/{$conv}/export")->assertOk();
        $this->assertStringContainsString('# Front', $export->getContent());
        $this->assertStringContainsString('(editada)', $export->getContent());

        $member = User::factory()->withOrganization($this->org, 'member')->create();
        $this->actingAs($member)->patchJson("/api/conversations/{$conv}/messages/{$msg}", ['body' => 'x'])->assertForbidden();
        $this->actingAs($member)->get("/api/conversations/{$conv}/export")->assertForbidden();
    }

    public function test_status_reports_scheduler_and_backup_health(): void
    {
        Cache::forget('sissa:scheduler:heartbeat');
        $services = collect($this->actingAs($this->owner)->getJson('/api/system/status')->json('data.services'))->keyBy('key');
        $this->assertSame('down', $services['scheduler']['status']);
        $this->assertArrayHasKey('backup', $services->all());

        Cache::forever('sissa:scheduler:heartbeat', now()->toIso8601String());
        $services = collect($this->actingAs($this->owner)->getJson('/api/system/status')->json('data.services'))->keyBy('key');
        $this->assertSame('ok', $services['scheduler']['status']);
    }
}
