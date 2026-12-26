<?php

namespace Tests\Feature\Api;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KillSwitchTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_activate_and_deactivate(): void
    {
        $owner = User::factory()->withOrganization(role: 'owner')->create();

        $this->actingAs($owner)->putJson('/api/kill-switch', ['active' => true, 'reason' => 'Teste'])
            ->assertOk()
            ->assertJsonPath('data.active', true)
            ->assertJsonPath('data.reason', 'Teste');

        $this->actingAs($owner)->getJson('/api/system/status')->assertJsonPath('data.kill_switch.active', true);

        $this->actingAs($owner)->putJson('/api/kill-switch', ['active' => false])
            ->assertOk()
            ->assertJsonPath('data.active', false);

        $this->assertDatabaseHas('activity_logs', ['event' => 'kill_switch.activated']);
        $this->assertDatabaseHas('activity_logs', ['event' => 'kill_switch.deactivated']);
    }

    public function test_member_cannot_change_kill_switch(): void
    {
        $member = User::factory()->withOrganization(role: 'member')->create();

        $this->actingAs($member)->putJson('/api/kill-switch', ['active' => true])->assertForbidden();
    }

    public function test_kill_switch_is_scoped_per_organization(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        $ownerA = User::factory()->withOrganization($orgA)->create();
        $ownerB = User::factory()->withOrganization($orgB)->create();

        $this->actingAs($ownerA)->putJson('/api/kill-switch', ['active' => true])->assertOk();

        $this->actingAs($ownerB)->getJson('/api/kill-switch')->assertJsonPath('data.active', false);
    }
}
