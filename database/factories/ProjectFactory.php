<?php

namespace Database\Factories;

use App\Models\Developer;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Project> */
class ProjectFactory extends Factory
{
    public function definition(): array
    {
        return [
            'developer_id' => Developer::factory(),
            'name' => fake()->words(3, true),
            'boundary' => ['type' => 'Polygon', 'coordinates' => [[[36.24, 33.50], [36.25, 33.50], [36.25, 33.51], [36.24, 33.50]]]],
        ];
    }
}
