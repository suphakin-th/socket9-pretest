<?php

namespace App\Repositories\Interfaces;

use App\Models\Order;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface OrderRepositoryInterface
{
    public function create(array $data): Order;

    public function findOrFail(int $id): Order;

    public function paginateDashboard(int $perPage = 50): LengthAwarePaginator;

    public function hasOrderInEvent(int $userId, int $productId, int $saleEventId): bool;
}
