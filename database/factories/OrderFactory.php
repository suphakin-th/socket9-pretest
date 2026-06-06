<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\SaleEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class OrderFactory extends Factory
{
    public function definition(): array
    {
        $price    = fake()->randomFloat(2, 10, 5000);
        $quantity = fake()->numberBetween(1, 5);

        return [
            'user_id'       => User::factory(),
            'product_id'    => Product::factory(),
            'sale_event_id' => SaleEvent::factory(),
            'quantity'      => $quantity,
            'unit_price'    => $price,
            'total_price'   => $price * $quantity,
            'status'        => fake()->randomElement(['pending', 'confirmed', 'cancelled']),
        ];
    }

    public function confirmed(): static
    {
        return $this->state(['status' => 'confirmed']);
    }

    public function cancelled(): static
    {
        return $this->state(['status' => 'cancelled']);
    }
}
