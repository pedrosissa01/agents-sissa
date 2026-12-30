<?php

namespace Database\Seeders;

use App\Models\Organization;
use App\Models\Project;
use Illuminate\Database\Seeder;

/**
 * Projeto inicial, com o nome da própria organização. Descrição, stack e instruções
 * são preenchidas pelo proprietário (não inventamos informações).
 */
class ProjectSeeder extends Seeder
{
    public function run(): void
    {
        Organization::query()->each(fn (Organization $org) => $this->seedFor($org));
    }

    public function seedFor(Organization $organization): void
    {
        Project::withTrashed()->firstOrCreate(
            ['organization_id' => $organization->getKey(), 'slug' => $organization->slug],
            ['name' => $organization->name, 'color' => '#C97D60', 'key' => Project::generateKey($organization->getKey(), $organization->name)],
        );
    }
}
