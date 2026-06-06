<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products');
            $table->foreignId('sale_event_id')->constrained('sale_events');
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->decimal('unit_price', 10, 2);
            $table->decimal('total_price', 10, 2);
            $table->enum('status', ['pending', 'confirmed', 'cancelled', 'refunded'])->default('pending');
            $table->softDeletes();
            $table->timestamps();

            // Composite index for the most common query pattern:
            // "fetch all orders by a specific user, filtered by status, sorted by created_at DESC"
            // -> WHERE user_id = ? AND status = ? ORDER BY created_at DESC
            // user_id first (equality filter, highest selectivity), then status (equality filter),
            // then created_at so MySQL can satisfy ORDER BY from the index without a filesort.
            // A single-column index on user_id alone would still require a filesort and a status filter scan.
            // Trade-off: extra 40-60 bytes per row in the index; heavier writes during order creation/update.
            $table->index(['user_id', 'status', 'created_at'], 'idx_orders_user_status_created');

            // Covers aggregation queries per sale event (dashboard totals, revenue).
            // Single-column because sale_event_id is the only filter in those queries.
            $table->index('sale_event_id', 'idx_orders_sale_event');

            // Unique constraint to prevent duplicate orders for the same user/product/event.
            // Enforces the business rule at the DB level, not just in application code.
            $table->unique(
                ['user_id', 'product_id', 'sale_event_id'],
                'idx_orders_unique_user_product_event'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
