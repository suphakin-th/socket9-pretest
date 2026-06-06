<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Models\SaleEvent;
use App\Models\User;
use GuzzleHttp\Client;
use GuzzleHttp\Pool;
use GuzzleHttp\Psr7\Request;
use Illuminate\Console\Command;

class StressTestOrderCommand extends Command
{
    protected $signature = 'sale:stress-test
                            {--stock=10     : Number of units to seed on the test product}
                            {--concurrent=500 : Number of concurrent order requests}';

    protected $description = 'Simulates concurrent order requests to verify stock is never oversold.';

    public function handle(): int
    {
        $stock      = (int) $this->option('stock');
        $concurrent = (int) $this->option('concurrent');

        // Set up: one product with limited stock, one active event, many users
        $product = Product::factory()->withStock($stock)->create(['name' => 'Stress Test Product']);
        $event   = SaleEvent::factory()->active()->create();
        $event->products()->attach($product->id, ['sale_price' => 9.99, 'max_qty_per_user' => 1]);

        $users  = User::factory($concurrent)->create();
        $tokens = $users->map(fn ($u) => $u->createToken('stress')->plainTextToken);

        $this->info("Running {$concurrent} concurrent requests for {$stock} units of stock...");

        $client  = new Client(['base_uri' => config('app.url'), 'http_errors' => false]);
        $success = 0;
        $failed  = 0;

        $requests = function () use ($tokens, $product, $event, $client) {
            foreach ($tokens as $token) {
                yield new Request(
                    'POST',
                    '/api/orders',
                    [
                        'Authorization' => "Bearer {$token}",
                        'Accept'        => 'application/json',
                        'Content-Type'  => 'application/json',
                    ],
                    json_encode([
                        'product_id'    => $product->id,
                        'sale_event_id' => $event->id,
                        'quantity'      => 1,
                    ])
                );
            }
        };

        $pool = new Pool($client, $requests(), [
            'concurrency' => $concurrent,
            'fulfilled'   => function ($response) use (&$success, &$failed) {
                $response->getStatusCode() === 201 ? $success++ : $failed++;
            },
            'rejected'    => function () use (&$failed) {
                $failed++;
            },
        ]);

        $pool->promise()->wait();

        $finalStock   = $product->fresh()->stock;
        $orderCount   = \App\Models\Order::where('product_id', $product->id)
            ->where('status', 'confirmed')
            ->count();

        $this->newLine();
        $this->table(
            ['Metric', 'Value'],
            [
                ['Requests sent',      $concurrent],
                ['Orders created',     $success],
                ['Requests rejected',  $failed],
                ['Final stock in DB',  $finalStock],
                ['Expected stock',     0],
                ['Stock correct?',     $finalStock === 0 ? 'YES' : 'NO - OVERSOLD!'],
                ['Confirmed orders',   $orderCount],
                ['Expected orders',    $stock],
                ['Orders correct?',    $orderCount === $stock ? 'YES' : 'NO'],
            ]
        );

        if ($finalStock !== 0 || $orderCount !== $stock) {
            $this->error('Concurrency test FAILED: stock or order count is wrong.');
            return self::FAILURE;
        }

        $this->info('Concurrency test PASSED.');
        return self::SUCCESS;
    }
}
