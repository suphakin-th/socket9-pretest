<?php

namespace App\Repositories;

use App\Models\SaleEvent;
use App\Repositories\Interfaces\SaleEventRepositoryInterface;

class SaleEventRepository implements SaleEventRepositoryInterface
{
    public function findOrFail(int $id): SaleEvent
    {
        return SaleEvent::findOrFail($id);
    }

    public function findActiveWithProduct(int $saleEventId, int $productId): ?SaleEvent
    {
        return SaleEvent::where('id', $saleEventId)
            ->where('status', 'active')
            ->where('starts_at', '<=', now())
            ->where('ends_at', '>=', now())
            ->whereHas('products', fn ($q) => $q->where('products.id', $productId))
            ->first();
    }
}
