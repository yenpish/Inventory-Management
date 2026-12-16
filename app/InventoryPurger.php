<?php

namespace App;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryPurger
{
    public const LABELS = [
        'equipment_replacements' => 'Replacement links', 'equipment_submissions' => 'Equipment submission keys',
        'equipment_assignments' => 'Assignments and returns', 'equipment_events' => 'Equipment activity', 'equipment' => 'Equipment units',
        'stocktake_entries' => 'Stocktake lines', 'stocktakes' => 'Stocktake sessions', 'stock_transfers' => 'Stock transfers (both sides)',
        'stock_counts' => 'Physical counts', 'stock_movements' => 'Stock movements', 'stock_balances' => 'Stock positions',
        'items' => 'Items', 'item_categories' => 'Categories', 'locations' => 'Locations',
    ];

    private function ids(string $table, string $column, array $ids): array
    {
        return DB::table($table)->whereIn($column, $ids)->pluck('id')->all();
    }

    /** @return array<string, Builder> */
    public function queries(?string $kind, array $ids): array
    {
        if ($kind === null) {
            return array_map(fn (string $table): Builder => DB::table($table), array_combine(array_keys(self::LABELS), array_keys(self::LABELS)));
        }
        $categoryIds = $kind === 'categories' ? $ids : [];
        $itemIds = $kind === 'items' ? $ids : $this->ids('items', 'item_category_id', $categoryIds);
        $locationIds = $kind === 'locations' ? $ids : [];
        do {
            $previous = $locationIds;
            $locationIds = array_values(array_unique([...$locationIds, ...$this->ids('locations', 'parent_id', $locationIds)]));
        } while ($previous !== $locationIds);
        $stockItemIds = $itemIds;
        foreach (['stock_balances', 'stock_movements', 'stock_counts'] as $table) {
            $stockItemIds = [...$stockItemIds, ...DB::table($table)->whereIn('location_id', $locationIds)->pluck('item_id')->all()];
        }
        $stockItemIds = array_values(array_unique([...$stockItemIds, ...DB::table('stock_transfers')->where(fn (Builder $q) => $q->whereIn('from_location_id', $locationIds)->orWhereIn('to_location_id', $locationIds))->pluck('item_id')->all(),
            ...DB::table('stocktake_entries')->whereIn('stocktake_id', $this->ids('stocktakes', 'location_id', $locationIds))->pluck('item_id')->all()]));
        $equipmentIds = array_values(array_unique([...($kind === 'equipment' ? $ids : []), ...$this->ids('equipment', 'item_id', $itemIds), ...$this->ids('equipment', 'location_id', $locationIds),
            ...DB::table('equipment_events')->where(fn (Builder $q) => $q->whereIn('from_location_id', $locationIds)->orWhereIn('to_location_id', $locationIds))->pluck('equipment_id')->all()]));
        $assignmentIds = $this->ids('equipment_assignments', 'equipment_id', $equipmentIds);
        $eventIds = $this->ids('equipment_events', 'equipment_id', $equipmentIds);
        $countIds = $this->ids('stock_counts', 'item_id', $stockItemIds);
        $entryIds = DB::table('stocktake_entries')->where(fn (Builder $q) => $q->whereIn('item_id', $stockItemIds)->orWhereIn('stock_count_id', $countIds))->pluck('id')->all();
        $affectedSessions = DB::table('stocktake_entries')->whereIn('id', $entryIds)->pluck('stocktake_id')->all();
        $emptySessions = DB::table('stocktakes')->where(fn (Builder $q) => $q->whereIn('id', $affectedSessions)->orWhereIn('location_id', $locationIds))->whereNotExists(fn (Builder $q) => $q->selectRaw('1')->from('stocktake_entries')->whereColumn('stocktake_id', 'stocktakes.id')->whereNotIn('id', $entryIds))->pluck('id')->all();

        return [
            'equipment_replacements' => DB::table('equipment_replacements')->where(fn (Builder $q) => $q->whereIn('faulty_equipment_id', $equipmentIds)->orWhereIn('spare_equipment_id', $equipmentIds)->orWhereIn('returned_assignment_id', $assignmentIds)->orWhereIn('replacement_assignment_id', $assignmentIds)->orWhereIn('repair_event_id', $eventIds)->orWhereIn('spare_transfer_event_id', $eventIds)),
            'equipment_submissions' => DB::table('equipment_submissions')->where(fn (Builder $q) => $q->whereIn('assignment_id', $assignmentIds)->orWhereIn('event_id', $eventIds)),
            'equipment_assignments' => DB::table('equipment_assignments')->whereIn('id', $assignmentIds),
            'equipment_events' => DB::table('equipment_events')->whereIn('id', $eventIds),
            'equipment' => DB::table('equipment')->whereIn('id', $equipmentIds),
            'stocktake_entries' => DB::table('stocktake_entries')->whereIn('id', $entryIds),
            'stocktakes' => DB::table('stocktakes')->whereIn('id', $emptySessions),
            'stock_transfers' => DB::table('stock_transfers')->whereIn('item_id', $stockItemIds),
            'stock_counts' => DB::table('stock_counts')->whereIn('id', $countIds),
            'stock_movements' => DB::table('stock_movements')->whereIn('item_id', $stockItemIds),
            'stock_balances' => DB::table('stock_balances')->whereIn('item_id', $stockItemIds),
            'items' => DB::table('items')->whereIn('id', $itemIds),
            'item_categories' => DB::table('item_categories')->whereIn('id', $categoryIds),
            'locations' => DB::table('locations')->whereIn('id', $locationIds),
        ];
    }

    public function recordSummaries(string $kind, array $ids): array
    {
        $references = match ($kind) {
            'categories' => [['items', 'item_category_id', 'items']],
            'items' => [['equipment', 'item_id', 'units'], ['stock_balances', 'item_id', 'balances'], ['stock_movements', 'item_id', 'movements'], ['stock_counts', 'item_id', 'counts']],
            'locations' => [['locations', 'parent_id', 'sub-locations'], ['equipment', 'location_id', 'units'], ['stock_balances', 'location_id', 'balances']],
            'equipment' => [['equipment_assignments', 'equipment_id', 'assignments'], ['equipment_events', 'equipment_id', 'activities']],
        };
        $summaries = array_fill_keys($ids, []);
        foreach ($references as [$table, $column, $label]) {
            foreach (DB::table($table)->whereIn($column, $ids)->select($column)->selectRaw('COUNT(*) AS total')->groupBy($column)->get() as $row) {
                $caption = (int) $row->total === 1 ? ($label === 'activities' ? 'activity' : rtrim($label, 's')) : $label;
                $summaries[$row->{$column}][] = $row->total.' '.$caption;
            }
        }

        return $summaries;
    }

    public function deletionPlan(string $kind, array $ids): array
    {
        $plan = $this->plan($kind, $ids);
        $queries = $this->queries($kind, $ids);
        $locks = [];
        foreach (['item_categories', 'items', 'locations', 'equipment'] as $table) {
            $locks[$table] = array_column($plan['records'][$table], 'id');
        }
        foreach (['stock_balances', 'stock_movements', 'stock_counts', 'stock_transfers'] as $table) {
            $locks['items'] = array_values(array_unique([...$locks['items'], ...(clone $queries[$table])->pluck('item_id')->all()]));
        }
        $locks['stocktakes'] = array_values(array_unique([...(clone $queries['stocktakes'])->pluck('id')->all(), ...(clone $queries['stocktake_entries'])->pluck('stocktake_id')->all()]));
        $locks['equipment_replacements'] = (clone $queries['equipment_replacements'])->pluck('id')->all();
        $blocked = null;
        if ($kind === 'locations') {
            $places = $locks['locations'];
            if (DB::table('equipment')->whereIn('id', $locks['equipment'])->whereNotIn('location_id', $places)->exists()) {
                $blocked = 'Equipment now at another location still refers to this location.';
            }
            foreach (['stock_balances', 'stock_movements', 'stock_counts', 'stocktakes'] as $table) {
                if ((clone $queries[$table])->whereNotIn('location_id', $places)->exists()) {
                    $blocked = 'Stock history also uses other locations. Delete the affected items separately.';
                }
            }
            if ((clone $queries['stock_transfers'])->where(fn (Builder $q) => $q->whereNotIn('from_location_id', $places)->orWhereNotIn('to_location_id', $places))->exists()) {
                $blocked = 'Stock transfers also use other locations. Delete the affected items separately.';
            }
        }

        $impact = [];
        foreach (['items' => 'item', 'equipment' => 'unit', 'locations' => 'sub-location'] as $table => $label) {
            $count = $plan['counts'][$table] - ($kind === $table ? count($ids) : 0);
            if ($count > 0) {
                $impact[] = $count.' '.$label.($count === 1 ? '' : 's');
            }
        }
        if (array_sum(array_intersect_key($plan['counts'], array_flip(['stock_balances', 'stock_movements', 'stock_counts', 'stock_transfers', 'stocktakes', 'stocktake_entries']))) > 0) {
            $impact[] = 'stock balances and history';
        }
        if (array_sum(array_intersect_key($plan['counts'], array_flip(['equipment_assignments', 'equipment_events', 'equipment_submissions']))) > 0) {
            $impact[] = 'assignments and equipment history';
        }
        if ($plan['counts']['equipment_replacements'] > 0) {
            $impact[] = 'replacement links';
        }

        return [...$plan, 'purpose' => 'record-deletion', 'locks' => $locks, 'blocked' => $blocked, 'impact' => implode(', ', $impact)];
    }

    public function deleteRecords(array $plan): void
    {
        foreach ($plan['locks'] as $table => $ids) {
            DB::table($table)->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
        }
        $current = $this->deletionPlan($plan['kind'], $plan['ids']);
        if ($current['fingerprint'] !== $plan['fingerprint']) {
            throw ValidationException::withMessages(['operation' => 'Records changed. Open Delete again.']);
        }
        if ($current['blocked'] !== null) {
            throw ValidationException::withMessages(['operation' => $current['blocked']]);
        }
        foreach ($this->queries($plan['kind'], $plan['ids']) as $table => $query) {
            if ($table === 'locations') {
                (clone $query)->update(['parent_id' => null]);
            }
            $query->delete();
        }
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

    public function plan(?string $kind, array $ids): array
    {
        abort_unless($kind === null || in_array($kind, ['categories', 'items', 'locations', 'equipment'], true), 422);
        $table = $kind === 'categories' ? 'item_categories' : $kind;
        if ($table !== null && ($ids === [] || DB::table($table)->whereIn('id', $ids)->count() !== count($ids))) {
            throw ValidationException::withMessages(['ids' => 'Selection changed. Select the records again.']);
        }
        $queries = $this->queries($kind, $ids);
        $counts = [];
        $records = [];
        foreach ($queries as $name => $query) {
            $counts[$name] = (clone $query)->count();
            if (in_array($name, ['equipment', 'items', 'item_categories', 'locations'], true)) {
                $records[$name] = (clone $query)->orderBy('id')->get()->map(fn ($row): array => ['id' => $row->id, 'name' => $row->asset_tag ?? $row->code.' ('.$row->name.')'])->all();
            }
        }
        $replacements = (clone $queries['equipment_replacements'])->get();
        $equipmentIds = array_column($records['equipment'], 'id');
        $counterparts = DB::table('equipment')->whereIn('id', $replacements->pluck('faulty_equipment_id')->merge($replacements->pluck('spare_equipment_id'))->unique())->whereNotIn('id', $equipmentIds)->pluck('asset_tag')->all();
        $resetItems = DB::table('items')->whereIn('id', (clone $queries['stock_balances'])->pluck('item_id')->merge((clone $queries['stock_movements'])->pluck('item_id'))->unique())->whereNotIn('id', array_column($records['items'], 'id'))->get(['id', 'code', 'name'])->all();
        $positions = (clone $queries['stock_balances'])->join('items', 'items.id', '=', 'stock_balances.item_id')->join('locations', 'locations.id', '=', 'stock_balances.location_id')->orderBy('stock_balances.id')->get(['stock_balances.item_id', 'stock_balances.location_id', 'stock_balances.quantity', 'stock_balances.minimum_quantity', 'items.code as item_code', 'items.unit_of_measure', 'locations.code as location_code', 'locations.name as location_name'])->all();
        $affectedSessions = (clone $queries['stocktake_entries'])->pluck('stocktake_id')->unique();
        $retainedSessions = DB::table('stocktakes')->whereIn('id', $affectedSessions)->whereNotIn('id', (clone $queries['stocktakes'])->pluck('id'))->get()->map(fn ($row): array => ['id' => $row->id, 'remaining_lines' => DB::table('stocktake_entries')->where('stocktake_id', $row->id)->whereNotIn('id', (clone $queries['stocktake_entries'])->pluck('id'))->count()])->all();

        return ['purpose' => 'local-maintenance', 'kind' => $kind, 'ids' => $ids, 'counts' => $counts, 'records' => $records,
            'counterparts' => $counterparts, 'reset_items' => $resetItems, 'positions' => $positions, 'retained_sessions' => $retainedSessions, 'fingerprint' => $this->fingerprint()];
    }

    public function verify(array $scope): void
    {
        if ($scope['fingerprint'] !== $this->fingerprint()) {
            throw ValidationException::withMessages(['operation' => 'Inventory changed after review. Nothing deleted. Review again.']);
        }
    }

    public function perform(User $user, array $scope, RecordBatchManager $operations, LocalMaintenance $maintenance): array
    {
        return $maintenance->withLock(function () use ($user, $scope, $operations, $maintenance): array {
            abort_unless($scope['grant'] === $maintenance->assertSafe(), 403, 'Maintenance enablement changed. Review again.');

            return $operations->execute($user, $scope, function () use ($scope): int {
                $this->verify($scope);
                $queries = $this->queries($scope['kind'], $scope['ids']);
                $count = 0;
                foreach ($queries as $table => $query) {
                    if ($table === 'locations') {
                        (clone $query)->update(['parent_id' => null]);
                    }
                    $count += $query->delete();
                }

                return $count;
            });
        });
    }

    public function export(array $scope): array
    {
        $this->verify($scope);
        abort_if(array_sum($scope['counts']) > 50000, 422, 'This export exceeds 50,000 records. Take a local database backup before proceeding.');
        $data = [];
        foreach ($this->queries($scope['kind'], $scope['ids']) as $table => $query) {
            $data[$table] = $query->orderBy('id')->get()->all();
        }

        return ['database' => DB::connection()->getDatabaseName(), 'exported_at' => now()->toIso8601String(), 'scope' => $scope['records'], 'tables' => $data];
    }
}
