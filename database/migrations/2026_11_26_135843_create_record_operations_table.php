<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('record_operations', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('payload_hash', 64);
            $table->unsignedInteger('record_count');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('record_operations');
    }
};
