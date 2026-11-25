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
        Schema::create('equipment_submissions', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->uuid('submission_key')->unique();
            $table->string('action', 16);
            $table->foreignId('assignment_id')->constrained('equipment_assignments')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('equipment_submissions');
    }
};
