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

    public function decrementStock(int $productId, int $qty): bool
    {
        // Single atomic UPDATE: checks and decrements in one statement.
        // No read-then-write gap means no overselling under concurrent requests.
        $affected = Product::where('id', $productId)
            ->where('stock', '>=', $qty)
            ->decrement('stock', $qty);

        return $affected > 0;
    }

    public function getTopSelling(int $limit = 10): Collection
    {
        // Count at the DB level — never loads all orders into memory.
        return Order::select('product_id', DB::raw('COUNT(*) as order_count'))
            ->with('product:id,name,price,sku')
            ->groupBy('product_id')
            ->orderByDesc('order_count')
            ->limit($limit)
            ->get();
    }
}
