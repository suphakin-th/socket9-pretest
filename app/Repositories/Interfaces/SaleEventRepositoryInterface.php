<?php

namespace App\Repositories\Interfaces;

use App\Models\SaleEvent;

interface SaleEventRepositoryInterface
{
    public function findOrFail(int $id): SaleEvent;

    public function findActiveWithProduct(int $saleEventId, int $productId): ?SaleEvent;
}
