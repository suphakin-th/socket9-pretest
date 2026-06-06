<?php

namespace App\Repositories;

use App\Models\Order;
use App\Repositories\Interfaces\OrderRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class OrderRepository implements OrderRepositoryInterface
{
    public function create(array $data): Order
    {
        return Order::create($data);
    }

    public function findOrFail(int $id): Order
    {
        return Order::with(['user:id,name,email', 'product:id,name,price', 'saleEvent:id,name'])
            ->findOrFail($id);
    }

    public function paginateDashboard(int $perPage = 50): LengthAwarePaginator
    {
        return Order::with(['user:id,name,email', 'product:id,name,price', 'saleEvent:id,name'])
            ->latest()
            ->paginate($perPage);
    }

    public function hasOrderInEvent(int $userId, int $productId, int $saleEventId): bool
    {
        return Order::where('user_id', $userId)
            ->where('product_id', $productId)
            ->where('sale_event_id', $saleEventId)
            ->whereNotIn('status', ['cancelled'])
            ->exists();
    }
}
