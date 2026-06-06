<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class UpdateDashboardCache implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries    = 5;
    public array $backoff = [5, 10, 30, 60, 120];

    // ShouldBeUnique: if 1,000 orders arrive in the same second, we queue
    // only one cache-rebuild job instead of 1,000 redundant ones.
    public int $uniqueFor = 10;

    public function __construct(public readonly int $saleEventId) {}

    public function uniqueId(): string
    {
        return "dashboard_cache_{$this->saleEventId}";
    }

    public function handle(): void
    {
        // Bust all paginated dashboard cache keys for this event
        Cache::forget("dashboard:orders:page:1");
        // In production, use Cache tags: Cache::tags(['dashboard'])->flush()
    }

    public function failed(\Throwable $e): void
    {
        Log::error('UpdateDashboardCache failed', [
            'sale_event_id' => $this->saleEventId,
            'error'         => $e->getMessage(),
        ]);
    }
}
