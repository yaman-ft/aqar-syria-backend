<?php

namespace Database\Factories;

use App\Models\Project;
use App\Models\ProjectPhase;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ProjectPhase> */
class ProjectPhaseFactory extends Factory
{
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'name' => fake()->words(2, true),
        ];
    }
}
