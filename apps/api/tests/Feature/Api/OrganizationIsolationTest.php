<?php

namespace Tests\Feature\Api;

use App\Enums\ActorType;
use App\Models\Organization;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Tests\TestCase;

class OrganizationIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_activity_feed_only_returns_current_organization_entries(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        $userA = User::factory()->withOrganization($orgA)->create();

        $logger = app(ActivityLogger::class);
        $logger->log('test.a', $orgA->id, ActorType::System);
        $logger->log('test.b', $orgB->id, ActorType::System);

        $response = $this->actingAs($userA)->getJson('/api/activity')->assertOk();

        $events = collect($response->json('data'))->pluck('event');
        $this->assertContains('test.a', $events);
        $this->assertNotContains('test.b', $events);
    }

    public function test_switching_current_organization_to_foreign_org_is_ignored(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        $user = User::factory()->withOrganization($orgA)->create();

        // Mesmo que o registro aponte para outra organização, o middleware valida a associação.
        $user->forceFill(['current_organization_id' => $orgB->id])->save();

        $this->actingAs($user)->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.current_organization.id', $orgA->id);
    }

    public function test_private_organization_channel_requires_membership(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        $user = User::factory()->withOrganization($orgA)->create();

        $this->assertTrue($user->belongsToOrganization($orgA));
        $this->assertFalse($user->belongsToOrganization($orgB));

        // A callback registrada em routes/channels.php aplica exatamente esta regra.
        $channels = Broadcast::getChannels();
        $this->assertTrue($channels->has('organization.{organizationId}'));
        $callback = $channels->get('organization.{organizationId}');
        $this->assertTrue($callback($user, $orgA->id));
        $this->assertFalse($callback($user, $orgB->id));
    }
}
