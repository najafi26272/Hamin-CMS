<?php

namespace Database\Factories;

use App\Models\Ticket;
use App\Models\TicketDepartment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Ticket>
 */
class TicketFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => fn () => User::create([
                'first_name' => $this->faker->firstName(),
                'last_name' => $this->faker->lastName(),
                'mobile' => '09'.$this->faker->unique()->numerify('#########'),
                'password' => 'secret123',
            ])->id,
            'department_id' => TicketDepartment::factory(),
            'subject' => $this->faker->sentence(5),
            'status' => 'open',
            'priority' => 'normal',
            'last_reply_at' => now(),
            'last_reply_by' => null,
            'closed_at' => null,
            'closed_by' => null,
        ];
    }

    public function closed(): static
    {
        return $this->state(fn (): array => [
            'status' => 'closed',
            'closed_at' => now(),
        ]);
    }

    public function answered(): static
    {
        return $this->state(fn (): array => [
            'status' => 'answered',
        ]);
    }

    public function urgent(): static
    {
        return $this->state(fn (): array => [
            'priority' => 'urgent',
        ]);
    }
}
