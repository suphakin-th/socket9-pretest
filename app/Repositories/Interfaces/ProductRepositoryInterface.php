<?php

namespace App\Repositories\Interfaces;

use App\Models\Product;

interface ProductRepositoryInterface
{
    public function findOrFail(int $id): Product;

    // Atomically decrement stock only if stock >= $quantity.
    // Returns true on success, false when stock is insufficient.
    public function decrementStock(int $productId, int $quantity): bool;

    public function getTopSelling(int $limit = 10): \Illuminate\Support\Collection;
}
