<?php

namespace Tests\Feature;

use App\Models\Organization;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ExportClaudeAgentsCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_base_seed_does_not_create_an_organization(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('organizations', 0);
    }

    public function test_uses_the_only_organization_when_none_is_given(): void
    {
        Organization::factory()->create(['slug' => 'acme', 'name' => 'Acme']);
        $path = storage_path('framework/testing/claude-export/claude-agents');

        $this->artisan('sissa:claude-agents', ['--path' => $path])->assertSuccessful();

        File::deleteDirectory(dirname($path));
    }

    public function test_fails_when_there_is_no_organization(): void
    {
        $this->artisan('sissa:claude-agents')->assertFailed();
    }
}
