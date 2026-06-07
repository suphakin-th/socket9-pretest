<?php

namespace Database\Seeders;

use App\Models\Order;
use App\Models\OrderLog;
use App\Models\Product;
use App\Models\SaleEvent;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->command->info('Seeding users...');
        $users = User::factory(500)->create();

        $this->command->info('Seeding products...');
        $products = Product::factory(200)->create();

        $this->command->info('Seeding sale events...');
        $events = SaleEvent::factory(20)
            ->recycle($users)
            ->create();

        $events->each(fn($event) => $event->products()->attach(
            $products->random(rand(1, 5))->pluck('id'),
            ['sale_price' => rand(50, 500) / 10, 'max_qty_per_user' => 2]
        ));

        $this->command->info('Seeding 100k orders (batched)...');
        $this->seedOrders($users, $products, $events);

        $this->command->info('Done.');
    }

    private function seedOrders(\Illuminate\Support\Collection $users, \Illuminate\Support\Collection $products, \Illuminate\Support\Collection $events): void
    {
        // Insert in batches of 1,000 to avoid memory exhaustion
        $batchSize = 1000;
        $total     = 100_000;
        $inserted  = 0;

        $userIds    = $users->pluck('id')->toArray();
        $productIds = $products->pluck('id')->toArray();
        $eventIds   = $events->pluck('id')->toArray();
        $statuses   = ['pending', 'confirmed', 'confirmed', 'confirmed', 'cancelled'];
        $now        = now()->toDateTimeString();

        while ($inserted < $total) {
            $batch = [];
            $count = min($batchSize, $total - $inserted);

            for ($i = 0; $i < $count; $i++) {
                $price    = bcdiv((string) rand(100, 50000), '100', 2);
                $quantity = rand(1, 3);
                $batch[]  = [
                    'user_id'       => $userIds[array_rand($userIds)],
                    'product_id'    => $productIds[array_rand($productIds)],
                    'sale_event_id' => $eventIds[array_rand($eventIds)],
                    'quantity'      => $quantity,
                    'unit_price'    => $price,
                    'total_price'   => bcmul($price, (string) $quantity, 2),
                    'status'        => $statuses[array_rand($statuses)],
                    'created_at'    => $now,
                    'updated_at'    => $now,
                ];
            }

            // Ignore duplicates that violate the unique constraint (user+product+event)
            DB::table('orders')->insertOrIgnore($batch);

            $inserted += $count;
            $this->command->info("  {$inserted}/{$total} orders inserted");
        }
    }
}
