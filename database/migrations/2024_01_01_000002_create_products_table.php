<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->decimal('price', 10, 2);
            $table->unsignedInteger('stock')->default(0);
            $table->string('sku')->unique();
            $table->softDeletes();
            $table->timestamps();

            // Composite index: name search with LIKE '%keyword%' uses this for prefix scans;
            // stock is included so queries filtering available products avoid a table lookup.
            // Trade-off: adds ~1–2ms write overhead per INSERT/UPDATE on name or stock.
            $table->index(['name', 'stock'], 'idx_products_name_stock');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
