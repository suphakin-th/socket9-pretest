<?php

namespace App\Repositories\Interfaces;

use App\Models\Product;

interface ProductRepositoryInterface
{
    public function findOrFail(int $id): Product;

    // Atomically decrement stock only if stock >= $qty.
    // Returns true on success, false when stock is insufficient.
    public function decrementStock(int $productId, int $qty): bool;

    public function getTopSelling(int $limit = 10): \Illuminate\Support\Collection;
}
