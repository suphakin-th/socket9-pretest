<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->enum('action', ['created', 'confirmed', 'cancelled', 'refunded', 'failed']);
            $table->json('payload');
            $table->foreignId('performed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->ipAddress('ip_address')->nullable();
            $table->timestamp('created_at')->useCurrent();
            // No updated_at: audit logs are immutable after creation
        });

        // Single-column index: audit log queries always start with a specific order_id.
        // Not composite because action is low-cardinality (5 values) and would not improve selectivity.
        // Trade-off: every INSERT appends to this index; acceptable since logs are write-once.
        Schema::table('order_logs', function (Blueprint $table) {
            $table->index('order_id', 'idx_order_logs_order_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_logs');
    }
};
