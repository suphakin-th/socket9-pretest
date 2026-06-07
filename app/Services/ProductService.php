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

    public function reduceStock(int $productId, int $quantity): void
    {
        if (!$this->products->decrementStock($productId, $quantity)) {
            throw new InsufficientStockException("Product #{$productId} has insufficient stock.");
        }
    }

    public function getTopSellingProducts(int $limit = 10): Collection
    {
        return $this->products->getTopSelling($limit);
    }
}
