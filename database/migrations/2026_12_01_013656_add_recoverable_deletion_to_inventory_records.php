<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['item_categories', 'items', 'locations', 'equipment'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dateTime('removed_at')->nullable()->index();
                $table->boolean('archived_before_removal')->default(false);
            });
        }
    }

    public function down(): void
    {
        foreach (['item_categories', 'items', 'locations', 'equipment'] as $name) {
            if (DB::table($name)->whereNotNull('removed_at')->exists()) {
                throw new RuntimeException('Restore or permanently delete recoverable records before rolling back this migration.');
            }
        }
        foreach (['item_categories', 'items', 'locations', 'equipment'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dropColumn(['removed_at', 'archived_before_removal']);
            });
        }
    }
};
