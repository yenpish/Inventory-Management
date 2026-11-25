<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('stock_counts', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->uuid('submission_key')->unique();
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->foreignId('location_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('movement_id')->nullable()->constrained('stock_movements')->restrictOnDelete();
            $table->decimal('recorded_quantity', 18, 4);
            $table->decimal('counted_quantity', 18, 4);
            $table->decimal('difference', 18, 4);
            $table->decimal('minimum_quantity', 18, 4)->nullable();
            $table->string('reason', 1000);
            $table->dateTime('occurred_at');
            $table->timestamps();
            $table->index(['item_id', 'location_id', 'id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_counts');
    }
};
