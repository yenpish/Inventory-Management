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
        Schema::table('equipment_submissions', function (Blueprint $table) {
            $table->unsignedBigInteger('assignment_id')->nullable()->change();
            $table->foreignId('event_id')->nullable()->constrained('equipment_events')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        throw new LogicException('This history migration is forward-only. Preserve event submissions.');
    }
};
