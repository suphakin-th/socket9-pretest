<?php

namespace App\Services;

use App\Exceptions\InsufficientStockException;
use App\Repositories\Interfaces\ProductRepositoryInterface;
use Illuminate\Support\Collection;

class ProductService
{
    public function __construct(
        private readonly ProductRepositoryInterface $products,
    ) {}

    public function reduceStock(int $productId, int $qty): bool
    {
        $decreased = $this->products->decrementStock($productId, $qty);

        if (!$decreased) {
            throw new InsufficientStockException("Product #{$productId} has insufficient stock.");
        }

        return true;
    }

    public function getTopSellingProducts(int $limit = 10): Collection
    {
        return $this->products->getTopSelling($limit);
    }
}
