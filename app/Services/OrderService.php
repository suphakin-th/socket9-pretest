<?php

namespace App\Services;

use App\Exceptions\InsufficientStockException;
use App\Jobs\PushOrderNotification;
use App\Jobs\SendOrderConfirmationEmail;
use App\Jobs\TriggerAnalyticsWebhook;
use App\Jobs\UpdateDashboardCache;
use App\Models\Order;
use App\Models\OrderLog;
use App\Repositories\Interfaces\OrderRepositoryInterface;
use App\Repositories\Interfaces\ProductRepositoryInterface;
use App\Repositories\Interfaces\SaleEventRepositoryInterface;
use Illuminate\Support\Facades\DB;

class OrderService
{
    public function __construct(
        private readonly OrderRepositoryInterface      $orders,
        private readonly ProductRepositoryInterface    $products,
        private readonly SaleEventRepositoryInterface  $saleEvents,
    ) {}

    public function placeOrder(int $userId, int $productId, int $saleEventId, int $quantity, string $ipAddress): Order
    {
        abort_if(
            $this->saleEvents->findActiveWithProduct($saleEventId, $productId) === null,
            422,
            'Sale event is not active or does not include this product.'
        );

        abort_if(
            $this->orders->hasOrderInEvent($userId, $productId, $saleEventId),
            422,
            'You have already placed an order for this product in this sale event.'
        );

        return DB::transaction(function () use ($userId, $productId, $saleEventId, $quantity, $ipAddress) {
            // Atomic decrement: single UPDATE prevents overselling under concurrent requests
            if (!$this->products->decrementStock($productId, $quantity)) {
                throw new InsufficientStockException();
            }

            $product = $this->products->findOrFail($productId);

            $order = $this->orders->create([
                'user_id'       => $userId,
                'product_id'    => $productId,
                'sale_event_id' => $saleEventId,
                'quantity'      => $quantity,
                'unit_price'    => $product->price,
                'total_price'   => bcmul((string) $product->price, (string) $quantity, 2),
                'status'        => 'confirmed',
            ]);

            // Written inside the transaction to guarantee audit integrity
            OrderLog::create([
                'order_id'     => $order->id,
                'action'       => 'created',
                'payload'      => $order->toArray(),
                'performed_by' => $userId,
                'ip_address'   => $ipAddress,
            ]);

            SendOrderConfirmationEmail::dispatch($order)->onQueue('emails');
            PushOrderNotification::dispatch($order)->onQueue('notifications');
            UpdateDashboardCache::dispatch($order->sale_event_id)->onQueue('analytics');
            TriggerAnalyticsWebhook::dispatch($order)->onQueue('analytics');

            return $order;
        });
    }
}
