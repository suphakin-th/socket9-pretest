<?php

namespace App\Jobs;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\RequestException;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TriggerAnalyticsWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries    = 3;
    public array $backoff = [60, 300, 600];

    public function __construct(public readonly Order $order) {}

    public function handle(): void
    {
        $webhookUrl = config('services.analytics.webhook_url');

        if (!$webhookUrl) {
            return;
        }

        Http::timeout(10)
            ->post($webhookUrl, [
                'event'      => 'order.created',
                'order_id'   => $this->order->id,
                'product_id' => $this->order->product_id,
                'event_id'   => $this->order->sale_event_id,
                'amount'     => $this->order->total_price,
                'timestamp'  => $this->order->created_at->toISOString(),
            ])
            ->throw();
    }

    public function failed(\Throwable $e): void
    {
        Log::error('TriggerAnalyticsWebhook failed', [
            'order_id' => $this->order->id,
            'error'    => $e->getMessage(),
        ]);
    }
}
