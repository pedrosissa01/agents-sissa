<?php

namespace Database\Seeders;

use App\Models\Organization;
use App\Models\Project;
use Illuminate\Database\Seeder;

/**
 * Projeto inicial. Apenas o nome: descrição, stack e instruções são preenchidas
 * pelo proprietário (não inventamos informações sobre produtos reais).
 */
class ProjectSeeder extends Seeder
{
    private const PROJECTS = [
        ['slug' => 'sissa-studio', 'name' => 'Sissa Studio', 'color' => '#C97D60'],
    ];

    public function run(): void
    {
        Organization::query()->each(fn (Organization $org) => $this->seedFor($org));
    }

    public function seedFor(Organization $organization): void
    {
        foreach (self::PROJECTS as $data) {
            Project::withTrashed()->firstOrCreate(
                ['organization_id' => $organization->getKey(), 'slug' => $data['slug']],
                ['name' => $data['name'], 'color' => $data['color'], 'key' => Project::generateKey($organization->getKey(), $data['name'])],
            );
        }
    }
}
