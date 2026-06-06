<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class OrderLogFactory extends Factory
{
    public function definition(): array
    {
        return [
            'order_id'     => Order::factory(),
            'action'       => fake()->randomElement(['created', 'confirmed', 'cancelled', 'refunded']),
            'payload'      => ['note' => fake()->sentence()],
            'performed_by' => User::factory(),
            'ip_address'   => fake()->ipv4(),
        ];
    }
}
