<?php

namespace Database\Factories;

use App\Models\Organization;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Project> */
class ProjectFactory extends Factory
{
    public function definition(): array
    {
        $name = 'Projeto '.fake()->unique()->numberBetween(1, 99999);

        return ['organization_id' => Organization::factory(), 'slug' => Str::slug($name), 'name' => $name];
    }
}
