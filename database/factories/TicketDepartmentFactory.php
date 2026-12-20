<?php

namespace Database\Factories;

use App\Models\TicketDepartment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TicketDepartment>
 */
class TicketDepartmentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'بخش '.$this->faker->unique()->words(2, true),
            'responder_id' => null,
            'description' => $this->faker->optional()->sentence(),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
