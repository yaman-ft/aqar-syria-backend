<?php

namespace Database\Factories;

use App\Models\SmartAlert;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SmartAlert> */
class SmartAlertFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => fn () => User::factory()->create()->uuid,
            'criteria' => ['min_area' => 100, 'max_price' => 200000],
            'channel' => 'push',
            'is_active' => true,
        ];
    }
}
