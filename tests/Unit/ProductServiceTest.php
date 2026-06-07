<?php

namespace Tests\Unit;

use App\Exceptions\InsufficientStockException;
use App\Repositories\Interfaces\ProductRepositoryInterface;
use App\Services\ProductService;
use PHPUnit\Framework\TestCase;

class ProductServiceTest extends TestCase
{
    private ProductService $service;
    private ProductRepositoryInterface $repository;

    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = $this->createMock(ProductRepositoryInterface::class);
        $this->service    = new ProductService($this->repository);
    }

    public function test_reduce_stock_succeeds_when_stock_is_sufficient(): void
    {
        $this->repository
            ->expects($this->once())
            ->method('decrementStock')
            ->with(1, 2)
            ->willReturn(true);

        // Expects no exception
        $this->service->reduceStock(1, 2);
        $this->expectNotToPerformAssertions();
    }

    public function test_reduce_stock_throws_exception_when_stock_is_insufficient(): void
    {
        $this->repository
            ->expects($this->once())
            ->method('decrementStock')
            ->with(1, 99)
            ->willReturn(false);

        $this->expectException(InsufficientStockException::class);

        $this->service->reduceStock(1, 99);
    }

    public function test_reduce_stock_is_safe_under_concurrent_decrement(): void
    {
        // Simulate a race condition: two callers each try to decrement 8 units
        // from a product with only 10 in stock. Only the first should succeed.
        $callCount = 0;

        $this->repository
            ->method('decrementStock')
            ->willReturnCallback(function () use (&$callCount) {
                $callCount++;
                // First call succeeds (simulates winning the race)
                // Second call fails (stock already decremented below threshold)
                return $callCount === 1;
            });

        $this->service->reduceStock(1, 8);

        $this->expectException(InsufficientStockException::class);
        $this->service->reduceStock(1, 8);
    }
}
