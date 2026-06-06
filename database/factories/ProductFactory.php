<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class ProductFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name'        => fake()->words(3, true),
            'description' => fake()->sentence(),
            'price'       => fake()->randomFloat(2, 10, 5000),
            'stock'       => fake()->numberBetween(0, 1000),
            'sku'         => strtoupper(fake()->unique()->bothify('SKU-####-????')),
        ];
    }

    public function outOfStock(): static
    {
        return $this->state(['stock' => 0]);
    }

    public function withStock(int $stock): static
    {
        return $this->state(['stock' => $stock]);
    }
}
