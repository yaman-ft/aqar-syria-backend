<?php

namespace Database\Factories;

use App\Models\PaymentPlan;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PaymentPlan> */
class PaymentPlanFactory extends Factory
{
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'installments' => 12,
            'down_payment' => 25000,
            'start_date' => today(),
        ];
    }
}
