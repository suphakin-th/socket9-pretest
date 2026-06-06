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

    public function placeOrder(int $userId, int $productId, int $saleEventId, int $quantity): Order
    {
        // --- SYNCHRONOUS (must finish before HTTP response) ---
        // Step 1: validate sale event is active and includes this product
        $event = $this->saleEvents->findActiveWithProduct($saleEventId, $productId);
        abort_if($event === null, 422, 'Sale event is not active or does not include this product.');

        // Step 1b: prevent duplicate order for same user/product/event
        abort_if(
            $this->orders->hasOrderInEvent($userId, $productId, $saleEventId),
            422,
            'You have already placed an order for this product in this sale event.'
        );

        return DB::transaction(function () use ($userId, $productId, $saleEventId, $quantity, $event) {
            // Step 2: decrement stock atomically — no overselling possible
            $decremented = $this->products->decrementStock($productId, $quantity);
            if (!$decremented) {
                throw new InsufficientStockException();
            }

            $product = $this->products->findOrFail($productId);

            // Step 3: create the order record
            $order = $this->orders->create([
                'user_id'       => $userId,
                'product_id'    => $productId,
                'sale_event_id' => $saleEventId,
                'quantity'      => $quantity,
                'unit_price'    => $product->price,
                'total_price'   => $product->price * $quantity,
                'status'        => 'confirmed',
            ]);

            // Step 5: write audit log — kept synchronous to guarantee audit integrity
            OrderLog::create([
                'order_id'     => $order->id,
                'action'       => 'created',
                'payload'      => $order->toArray(),
                'performed_by' => $userId,
                'ip_address'   => request()->ip(),
            ]);

            // --- ASYNCHRONOUS (queued, does not block the response) ---
            // Step 4: confirmation email
            SendOrderConfirmationEmail::dispatch($order)->onQueue('emails');

            // Step 6: real-time browser notification
            PushOrderNotification::dispatch($order)->onQueue('notifications');

            // Step 7: invalidate and rebuild the merchant dashboard cache
            UpdateDashboardCache::dispatch($order->sale_event_id)->onQueue('analytics');

            // Step 8: third-party analytics webhook
            TriggerAnalyticsWebhook::dispatch($order)->onQueue('analytics');

            return $order;
        });
    }
}
