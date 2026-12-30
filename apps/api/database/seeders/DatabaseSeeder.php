<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed base para organizações existentes. Organização e usuário NÃO são
     * criados aqui (sem senhas padrão): use `php artisan sissa:create-owner`.
     */
    public function run(): void
    {
        $this->call([AgentSeeder::class, ProjectSeeder::class, WorkflowSeeder::class]);
    }
}
