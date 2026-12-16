<?php

namespace App;

use App\Models\User;
use Database\Seeders\DemoInventorySeeder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class DemoWorkspace
{
    public function candidate(): bool
    {
        return DB::getDefaultConnection() === 'demo' || DB::connection()->getDatabaseName() === 'inventory_demo';
    }

    public function assertSafe(): void
    {
        abort_unless(app()->environment('local') && DB::getDefaultConnection() === 'demo' && DB::connection()->getDriverName() === 'mysql' && DB::connection()->getDatabaseName() === 'inventory_demo' && empty(config('database.connections.demo.url')), 403, 'Demo data controls require the isolated local demo connection.');
        abort_unless(DB::selectOne('SELECT DATABASE() AS name')->name === 'inventory_demo' && Schema::hasTable('demo_environment') && DB::table('demo_environment')->where('marker', 'inventory-prototype-demo-v1')->lockForUpdate()->first() !== null, 403, 'The selected database is not a marked demo workspace.');
    }

    public function lock(): void
    {
        $this->assertSafe();
        abort_unless(DB::table('demo_environment')->where('marker', 'inventory-prototype-demo-v1')->lockForUpdate()->first() !== null, 403);
    }

    public function plan(string $action, array $ids = []): array
    {
        $this->assertSafe();
        $kind = match ($action) {
            'reset-items' => 'items', 'reset-equipment' => 'equipment', 'clear', 'restore' => null,
        };
        if ($kind !== null && DB::table($kind)->whereIn('id', $ids)->count() !== count($ids)) {
            throw ValidationException::withMessages(['ids' => 'One or more selected demo records no longer exist.']);
        }
        $queries = $this->queries($kind, $ids);
        $counts = [];
        foreach ($queries as $table => $query) {
            $counts[$table] = $query->count();
        }
        $names = $kind === null ? [] : DB::table($kind)->whereIn('id', $ids)->get()->map(fn ($row): string => $kind === 'equipment' ? $row->asset_tag : $row->code.' ('.$row->name.')')->all();

        return ['purpose' => 'demo', 'action' => $action, 'ids' => $ids, 'counts' => $counts, 'names' => $names, 'fingerprint' => $this->fingerprint()];
    }

    public function fingerprint(): string
    {
        $hash = hash_init('sha256');
        foreach ($this->queries(null, []) as $table => $query) {
            hash_update($hash, $table);
            foreach ($query->orderBy('id')->cursor() as $row) {
                hash_update($hash, json_encode($row, JSON_THROW_ON_ERROR));
            }
        }

        return hash_final($hash);
    }

    public function perform(User $user, array $scope, RecordBatchManager $operations): array
    {
        $this->assertSafe();

        return DB::transaction(function () use ($user, $scope, $operations): array {
            $this->lock();

            return $operations->execute($user, $scope, function () use ($scope): int {
                if ($scope['fingerprint'] !== $this->fingerprint()) {
                    throw ValidationException::withMessages(['operation' => 'Demo records changed after review. Nothing changed. Review again.']);
                }
                if ($scope['action'] === 'restore') {
                    if (array_sum($scope['counts']) !== 0) {
                        throw ValidationException::withMessages(['operation' => 'Clear the demo workspace before restoring the sample.']);
                    }
                    app(DemoInventorySeeder::class)->run();

                    return 1;
                }
                $kind = match ($scope['action']) {
                    'clear' => null, 'reset-items' => 'items', 'reset-equipment' => 'equipment',
                };
                $count = 0;
                foreach ($this->queries($kind, $scope['ids']) as $table => $query) {
                    if ($table === 'locations' && $kind === null) {
                        DB::table('locations')->update(['parent_id' => null]);
                    }
                    $count += $query->delete();
                }

                return $count;
            });
        }, attempts: 3);
    }

    /** @return array<string, Builder> */
    private function queries(?string $kind, array $ids): array
    {
        $equipmentIds = $kind === 'equipment' ? $ids : ($kind === 'items' ? DB::table('equipment')->whereIn('item_id', $ids)->pluck('id')->all() : null);
        $assignmentIds = DB::table('equipment_assignments')->when($equipmentIds !== null, fn (Builder $query) => $query->whereIn('equipment_id', $equipmentIds))->pluck('id');
        $eventIds = DB::table('equipment_events')->when($equipmentIds !== null, fn (Builder $query) => $query->whereIn('equipment_id', $equipmentIds))->pluck('id');
        $queries = [
            'equipment_replacements' => DB::table('equipment_replacements')->when($equipmentIds !== null, fn (Builder $query) => $query->where(fn (Builder $query) => $query->whereIn('faulty_equipment_id', $equipmentIds)->orWhereIn('spare_equipment_id', $equipmentIds))),
            'equipment_submissions' => DB::table('equipment_submissions')->when($equipmentIds !== null, fn (Builder $query) => $query->where(fn (Builder $query) => $query->whereIn('assignment_id', $assignmentIds)->orWhereIn('event_id', $eventIds))),
            'equipment_assignments' => DB::table('equipment_assignments')->when($equipmentIds !== null, fn (Builder $query) => $query->whereIn('equipment_id', $equipmentIds)),
            'equipment_events' => DB::table('equipment_events')->when($equipmentIds !== null, fn (Builder $query) => $query->whereIn('equipment_id', $equipmentIds)),
            'equipment' => DB::table('equipment')->when($equipmentIds !== null, fn (Builder $query) => $query->whereIn('id', $equipmentIds)),
        ];
        if ($kind !== 'equipment') {
            $selectedCounts = DB::table('stock_counts')->when($kind === 'items', fn (Builder $query) => $query->whereIn('item_id', $ids))->pluck('id');
            $emptySessions = DB::table('stocktakes')->whereNotExists(fn (Builder $query) => $query->selectRaw('1')->from('stocktake_entries')->whereColumn('stocktake_id', 'stocktakes.id')->whereNotIn('stock_count_id', $selectedCounts))->pluck('id');
            $queries['stocktake_entries'] = DB::table('stocktake_entries')->when($kind === 'items', fn (Builder $query) => $query->whereIn('stock_count_id', $selectedCounts));
            $queries['stocktakes'] = DB::table('stocktakes')->when($kind === 'items', fn (Builder $query) => $query->whereIn('id', $emptySessions));
            foreach (['stock_transfers', 'stock_counts', 'stock_movements', 'stock_balances'] as $table) {
                $queries[$table] = DB::table($table)->when($kind === 'items', fn (Builder $query) => $query->whereIn('item_id', $ids));
            }
            $queries['items'] = DB::table('items')->when($kind === 'items', fn (Builder $query) => $query->whereIn('id', $ids));
        }
        if ($kind === null) {
            $queries['item_categories'] = DB::table('item_categories');
            $queries['locations'] = DB::table('locations');
        }

        return $queries;
    }
}
