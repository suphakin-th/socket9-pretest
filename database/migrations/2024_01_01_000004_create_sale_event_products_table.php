<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sale_event_products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_event_id')->constrained('sale_events')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->decimal('sale_price', 10, 2);
            $table->unsignedSmallInteger('max_qty_per_user')->default(1);
            $table->timestamps();

            // Unique composite: one product can appear in a sale event only once.
            // Also serves as the lookup index when validating an order (is this product in this event?).
            // Single composite is better than two separate indexes here because queries always
            // filter on both columns together.
            $table->unique(['sale_event_id', 'product_id'], 'idx_sep_event_product');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_event_products');
    }
};
