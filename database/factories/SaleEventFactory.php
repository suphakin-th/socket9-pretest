<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class SaleEventFactory extends Factory
{
    public function definition(): array
    {
        $start = fake()->dateTimeBetween('-1 week', '+1 week');
        $end   = fake()->dateTimeBetween($start, '+2 weeks');

        return [
            'merchant_id' => User::factory(),
            'name'        => fake()->words(4, true).' Flash Sale',
            'description' => fake()->sentence(),
            'status'      => 'active',
            'starts_at'   => $start,
            'ends_at'     => $end,
        ];
    }

    public function active(): static
    {
        return $this->state([
            'status'    => 'active',
            'starts_at' => now()->subMinute(),
            'ends_at'   => now()->addHour(),
        ]);
    }

    public function ended(): static
    {
        return $this->state([
            'status'    => 'ended',
            'starts_at' => now()->subDays(2),
            'ends_at'   => now()->subDay(),
        ]);
    }
}
