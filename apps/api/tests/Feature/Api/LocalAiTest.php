<?php

namespace Tests\Feature\Api;

use App\Models\Organization;
use App\Models\PersonalAccessToken;
use App\Models\User;
use App\Services\McpPresence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LocalAiTest extends TestCase
{
    use RefreshDatabase;

    public function test_local_ai_is_not_reported_as_claude_code(): void
    {
        $org = Organization::factory()->create();
        $owner = User::factory()->withOrganization($org)->create();
        $token = $this->actingAs($owner)->postJson('/api/mcp-tokens', ['name' => 'IA local'])->assertCreated()->json('data.plain_text_token');
        $this->app['auth']->forgetGuards();
        $presence = app(McpPresence::class);

        $this->withHeaders(['Authorization' => "Bearer {$token}", 'X-Sissa-Client' => 'local-ai:qwen2.5:7b'])
            ->getJson('/api/mcp/whoami')->assertOk();

        $this->assertSame('local-ai:qwen2.5:7b', PersonalAccessToken::query()->sole()->mcp_client);
        $this->assertSame('connected', $presence->localAiStatus($org->id)['status']);
        $this->assertStringContainsString('qwen2.5:7b', $presence->localAiStatus($org->id)['detail']);
        $this->assertNotSame('connected', $presence->integrationStatus($org->id)['status']);

        // O mesmo token usado sem o cabeçalho volta a contar como cliente MCP.
        $this->app['auth']->forgetGuards();
        $this->flushHeaders()->withHeader('Authorization', "Bearer {$token}")->getJson('/api/mcp/whoami')->assertOk();

        $this->assertSame('connected', $presence->integrationStatus($org->id)['status']);
        $this->assertSame('not_configured', $presence->localAiStatus($org->id)['status']);
    }
}
