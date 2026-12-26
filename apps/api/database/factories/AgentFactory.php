<?php

namespace Database\Factories;

use App\Enums\AgentStatus;
use App\Models\Agent;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Agent> */
class AgentFactory extends Factory
{
    public function definition(): array
    {
        $name = Str::ucfirst(fake()->unique()->word()).fake()->numberBetween(1, 999);

        return [
            'organization_id' => Organization::factory(),
            'slug' => Str::slug($name),
            'name' => $name,
            'role_title' => 'Agente de teste',
            'description' => 'Agente criado em teste.',
            'specialties' => [],
            'status' => AgentStatus::Offline,
        ];
    }
}
