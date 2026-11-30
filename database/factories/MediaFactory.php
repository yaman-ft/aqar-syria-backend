<?php

namespace Database\Factories;

use App\Models\Media;
use App\Models\Project;
use App\Models\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Media> */
class MediaFactory extends Factory
{
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'url' => fake()->url(),
            'type' => 'image',
        ];
    }

    public function forProject(Project $project): static
    {
        return $this->state([
            'property_id' => null,
            'project_id' => $project->id,
            'type' => 'tour_360',
        ]);
    }
}
