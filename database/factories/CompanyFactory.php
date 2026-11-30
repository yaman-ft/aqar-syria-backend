<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Company> */
class CompanyFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => fn () => User::factory()->create()->uuid,
            'license_number' => fake()->unique()->bothify('LIC-#####'),
            'verified_badge' => false,
        ];
    }
}
