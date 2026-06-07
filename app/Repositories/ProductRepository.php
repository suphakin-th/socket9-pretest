<?php

namespace App\Repositories;

use App\Models\Order;
use App\Models\Product;
use App\Repositories\Interfaces\ProductRepositoryInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ProductRepository implements ProductRepositoryInterface
{
    public function findOrFail(int $id): Product
    {
        return Product::findOrFail($id);
    }

    public function decrementStock(int $productId, int $quantity): bool
    {
        // No read-then-write gap — prevents overselling under concurrent requests
        return Product::where('id', $productId)
            ->where('stock', '>=', $quantity)
            ->decrement('stock', $quantity) > 0;
    }

    public function getTopSelling(int $limit = 10): Collection
    {
        return Order::select('product_id', DB::raw('COUNT(*) as order_count'))
            ->where('status', 'confirmed')
            ->with('product:id,name,price,sku')
            ->groupBy('product_id')
            ->orderByDesc('order_count')
            ->limit($limit)
            ->get();
    }
}
