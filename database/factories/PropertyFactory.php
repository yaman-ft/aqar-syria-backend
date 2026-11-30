<?php

namespace Database\Factories;

use App\Models\Location;
use App\Models\Property;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Property> */
class PropertyFactory extends Factory
{
    public function definition(): array
    {
        return [
            'owner_id' => fn () => User::factory()->create()->uuid,
            'location_id' => Location::factory(),
            'title' => fake()->words(4, true),
            'description' => fake()->paragraph(),
            'price' => 150000,
            'area' => 120,
            'rooms' => 3,
            'age' => 5,
            'type' => 'sale',
            'location' => ['type' => 'Point', 'coordinates' => [36.25, 33.50]],
        ];
    }
}
