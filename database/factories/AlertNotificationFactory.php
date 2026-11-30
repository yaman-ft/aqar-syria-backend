<?php

namespace Database\Factories;

use App\Models\AlertNotification;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AlertNotification> */
class AlertNotificationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => fn () => User::factory()->create()->uuid,
            'message' => fake()->sentence(),
            'channel' => 'push',
        ];
    }
}
