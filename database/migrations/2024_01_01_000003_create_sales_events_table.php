<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sale_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained('users')->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->enum('status', ['draft', 'active', 'ended', 'cancelled'])->default('draft');
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->timestamps();

            // Composite index: the most common query is "find active events in a time window".
            // status + starts_at + ends_at together allow the optimizer to filter by status
            // first (high selectivity when status = 'active'), then narrow by date range.
            // Trade-off: every status transition (draft -> active -> ended) rewrites this index entry.
            $table->index(['status', 'starts_at', 'ends_at'], 'idx_sale_events_status_window');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_events');
    }
};
