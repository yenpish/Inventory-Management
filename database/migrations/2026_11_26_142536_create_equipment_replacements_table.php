<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('equipment_replacements', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->id();
            $table->uuid('submission_key')->unique();
            $table->foreignId('faulty_equipment_id')->constrained('equipment')->restrictOnDelete();
            $table->foreignId('spare_equipment_id')->constrained('equipment')->restrictOnDelete();
            $table->foreignId('returned_assignment_id')->unique()->constrained('equipment_assignments')->restrictOnDelete();
            $table->foreignId('replacement_assignment_id')->unique()->constrained('equipment_assignments')->restrictOnDelete();
            $table->foreignId('repair_event_id')->unique()->constrained('equipment_events')->restrictOnDelete();
            $table->foreignId('spare_transfer_event_id')->nullable()->unique()->constrained('equipment_events')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('problem', 1000);
            $table->string('reason', 1000);
            $table->dateTime('completed_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('equipment_replacements');
    }
};
