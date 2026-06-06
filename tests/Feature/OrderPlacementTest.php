<?php

namespace Tests\Feature;

use App\Jobs\SendOrderConfirmationEmail;
use App\Jobs\TriggerAnalyticsWebhook;
use App\Jobs\UpdateDashboardCache;
use App\Models\Product;
use App\Models\SaleEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class OrderPlacementTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Product $product;
    private SaleEvent $event;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();

        $this->user    = User::factory()->create();
        $this->product = Product::factory()->withStock(10)->create();
        $this->event   = SaleEvent::factory()->active()->create(['merchant_id' => $this->user->id]);

        $this->event->products()->attach($this->product->id, [
            'sale_price'       => 99.99,
            'max_qty_per_user' => 2,
        ]);
    }

    public function test_authenticated_user_can_place_an_order(): void
    {
        $response = $this->actingAs($this->user)
            ->postJson('/api/orders', [
                'product_id'    => $this->product->id,
                'sale_event_id' => $this->event->id,
                'quantity'      => 1,
            ]);

        $response->assertCreated()
            ->assertJsonPath('status', 'confirmed');

        $this->assertDatabaseHas('orders', [
            'user_id'    => $this->user->id,
            'product_id' => $this->product->id,
            'status'     => 'confirmed',
        ]);

        // Stock was decremented
        $this->assertDatabaseHas('products', [
            'id'    => $this->product->id,
            'stock' => 9,
        ]);

        // Async jobs were queued
        Queue::assertPushed(SendOrderConfirmationEmail::class);
        Queue::assertPushed(UpdateDashboardCache::class);
        Queue::assertPushed(TriggerAnalyticsWebhook::class);
    }

    public function test_order_fails_when_product_is_out_of_stock(): void
    {
        $soldOut = Product::factory()->outOfStock()->create();
        $this->event->products()->attach($soldOut->id, [
            'sale_price'       => 9.99,
            'max_qty_per_user' => 2,
        ]);

        $response = $this->actingAs($this->user)
            ->postJson('/api/orders', [
                'product_id'    => $soldOut->id,
                'sale_event_id' => $this->event->id,
                'quantity'      => 1,
            ]);

        $response->assertStatus(422)
            ->assertJsonPath('message', fn ($v) => str_contains($v, 'stock'));

        Queue::assertNothingPushed();
    }

    public function test_unauthenticated_request_is_rejected(): void
    {
        $response = $this->postJson('/api/orders', [
            'product_id'    => $this->product->id,
            'sale_event_id' => $this->event->id,
            'quantity'      => 1,
        ]);

        $response->assertUnauthorized();
    }

    public function test_duplicate_order_in_same_sale_event_is_rejected(): void
    {
        // Place first order successfully
        $this->actingAs($this->user)
            ->postJson('/api/orders', [
                'product_id'    => $this->product->id,
                'sale_event_id' => $this->event->id,
                'quantity'      => 1,
            ])
            ->assertCreated();

        // Second order for same product in same event should be rejected
        $response = $this->actingAs($this->user)
            ->postJson('/api/orders', [
                'product_id'    => $this->product->id,
                'sale_event_id' => $this->event->id,
                'quantity'      => 1,
            ]);

        $response->assertStatus(422)
            ->assertJsonPath('message', fn ($v) => str_contains($v, 'already placed'));
    }
}
