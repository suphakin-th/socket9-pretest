<?php

namespace App\Jobs;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SendOrderConfirmationEmail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    // Retry up to 3 times with exponential back-off (30s, 60s, 120s)
    public int $tries   = 3;
    public array $backoff = [30, 60, 120];

    public function __construct(public readonly Order $order) {}

    public function handle(): void
    {
        $this->order->loadMissing(['user', 'product', 'saleEvent']);

        // Placeholder: swap Mail::raw for a proper Mailable in production
        Mail::raw(
            "Your order #{$this->order->id} for {$this->order->product->name} has been confirmed.",
            fn ($message) => $message
                ->to($this->order->user->email)
                ->subject("Order #{$this->order->id} Confirmed")
        );
    }

    public function failed(\Throwable $e): void
    {
        Log::error('SendOrderConfirmationEmail failed', [
            'order_id' => $this->order->id,
            'error'    => $e->getMessage(),
        ]);
    }
}
