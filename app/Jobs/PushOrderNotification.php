<?php

namespace App\Jobs;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class PushOrderNotification implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries    = 3;
    public array $backoff = [10, 30, 60];

    public function __construct(public readonly Order $order) {}

    public function handle(): void
    {
        // Placeholder: replace with event(new OrderConfirmed($this->order))
        // for a real Laravel Echo / Pusher broadcast
        \Illuminate\Support\Facades\Log::info('OrderNotification dispatched', [
            'order_id' => $this->order->id,
            'user_id'  => $this->order->user_id,
        ]);
    }

    public function failed(\Throwable $e): void
    {
        Log::error('PushOrderNotification failed', [
            'order_id' => $this->order->id,
            'error'    => $e->getMessage(),
        ]);
    }
}
