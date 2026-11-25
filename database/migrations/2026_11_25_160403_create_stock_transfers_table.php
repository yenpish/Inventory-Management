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
        Schema::create('stock_transfers', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->uuid('submission_key')->unique();
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->foreignId('from_location_id')->constrained('locations')->restrictOnDelete();
            $table->foreignId('to_location_id')->constrained('locations')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('issue_movement_id')->unique()->constrained('stock_movements')->restrictOnDelete();
            $table->foreignId('receipt_movement_id')->unique()->constrained('stock_movements')->restrictOnDelete();
            $table->decimal('quantity', 18, 4);
            $table->string('reason', 1000);
            $table->string('reference')->nullable();
            $table->dateTime('occurred_at');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_transfers');
    }
};
