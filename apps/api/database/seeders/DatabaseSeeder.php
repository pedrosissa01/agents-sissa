<?php

namespace Database\Seeders;

use App\Models\Organization;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed base. Usuários NÃO são criados aqui (sem senhas padrão):
     * use `php artisan sissa:create-owner`.
     */
    public function run(): void
    {
        Organization::query()->firstOrCreate(['slug' => 'sissa-studio'], ['name' => 'Sissa Studio']);

        $this->call([AgentSeeder::class, ProjectSeeder::class, WorkflowSeeder::class]);
    }
}
