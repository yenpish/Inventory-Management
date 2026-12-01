<?php

namespace App;

use App\Models\Equipment;
use App\Models\Item;
use App\Models\Location;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeletedRecordManager
{
    public const TABLES = ['categories' => 'item_categories', 'items' => 'items', 'locations' => 'locations', 'equipment' => 'equipment'];

    public function __construct(private RecordManager $records, private InventoryPurger $purger) {}

    public function trashPlan(string $kind, array $ids): array
    {
        if (DB::table(self::TABLES[$kind])->whereIn('id', $ids)->whereNull('removed_at')->count() !== count($ids)) {
            throw ValidationException::withMessages(['record' => 'This record is already in Deleted Items.']);
        }
        $entities = array_fill_keys(array_values(self::TABLES), []);
        $entities[self::TABLES[$kind]] = $ids;
        if ($kind === 'categories') {
            $entities['items'] = DB::table('items')->whereIn('item_category_id', $ids)->pluck('id')->all();
        }
        if ($kind === 'locations') {
            do {
                $before = $entities['locations'];
                $entities['locations'] = array_values(array_unique([...$before, ...DB::table('locations')->whereIn('parent_id', $before)->pluck('id')->all()]));
            } while ($before !== $entities['locations']);
        }
        if ($kind !== 'equipment') {
            $entities['equipment'] = DB::table('equipment')->where(fn ($q) => $q->whereIn('item_id', $entities['items'])->orWhereIn('location_id', $entities['locations']))->pluck('id')->all();
        }
        foreach ($entities as $table => $values) {
            $entities[$table] = DB::table($table)->whereIn('id', $values)->whereNull('removed_at')->orderBy('id')->pluck('id')->all();
        }

        return ['purpose' => 'recoverable-delete', 'kind' => $kind, 'ids' => $ids, 'entities' => $entities, 'fingerprint' => $this->purger->fingerprint(), 'counts' => array_map('count', $entities), 'blocked' => null, 'impact' => ''];
    }

    private function lock(array $entities): void
    {
        foreach ($entities as $table => $ids) {
            DB::table($table)->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
        }
    }

    private function verify(array $scope): void
    {
        if ($scope['fingerprint'] !== $this->purger->fingerprint()) {
            throw ValidationException::withMessages(['operation' => 'Records changed. Open the confirmation again.']);
        }
    }

    public function trash(array $scope): void
    {
        $this->lock($scope['entities']);
        $this->verify($scope);
        $current = $this->trashPlan($scope['kind'], $scope['ids']);
        if ($scope['entities'] !== $current['entities']) {
            throw ValidationException::withMessages(['operation' => 'Related records changed. Open Delete again.']);
        }
        foreach ($scope['entities'] as $table => $ids) {
            foreach (DB::table($table)->whereIn('id', $ids)->get(['id', 'deleted_at', 'removed_at']) as $record) {
                if ($record->removed_at !== null) {
                    throw ValidationException::withMessages(['operation' => 'This record is already in Deleted Items.']);
                }
                DB::table($table)->where('id', $record->id)->update(['archived_before_removal' => $record->deleted_at !== null, 'removed_at' => now(), 'deleted_at' => $record->deleted_at ?? now(), 'updated_at' => now()]);
            }
        }
    }

    public function review(User $actor, array $selection, string $action, RecordBatchManager $operations): array
    {
        return DB::transaction(function () use ($actor, $selection, $action, $operations): array {
            $rows = [];
            $entities = array_fill_keys(array_values(self::TABLES), []);
            $groups = [];
            foreach ($selection as $key) {
                [$kind, $id] = explode(':', $key);
                $record = $this->records->find($kind, (int) $id);
                if ($record->removed_at === null) {
                    throw ValidationException::withMessages(['records' => 'Choose records from Deleted Items.']);
                }
                $rows[] = ['kind' => $kind, 'id' => $record->id, 'name' => $record->name ?? $record->asset_tag, 'code' => $record->code ?? $record->asset_tag, 'reason' => null];
                $entities[self::TABLES[$kind]][] = $record->id;
                $groups[$kind][] = $record->id;
            }
            $deletion = ['counts' => array_map('count', $entities), 'blocked' => null, 'impact' => '', 'counterparts' => []];
            $locks = $entities;
            if ($action === 'recover') {
                $visited = [];
                foreach ($rows as $row) {
                    $this->parentLocks($this->records->find($row['kind'], $row['id']), $locks, $visited);
                }
            }
            if ($action === 'permanent') {
                $entities = array_fill_keys(array_keys(InventoryPurger::LABELS), []);
                foreach ($groups as $kind => $ids) {
                    $plan = $this->purger->deletionPlan($kind, $ids);
                    $deletion['blocked'] ??= $plan['blocked'];
                    $deletion['counterparts'] = [...$deletion['counterparts'], ...$plan['counterparts']];
                    foreach ($plan['locks'] as $table => $values) {
                        $locks[$table] = array_values(array_unique([...($locks[$table] ?? []), ...$values]));
                    }
                    foreach ($this->purger->queries($kind, $ids) as $table => $query) {
                        $entities[$table] = array_values(array_unique([...$entities[$table], ...$query->pluck('id')->all()]));
                    }
                }
                $deletion['counts'] = array_map('count', $entities);
                $deletion['impact'] = 'related stock and equipment history';
            }
            $scope = ['purpose' => 'deleted-records', 'action' => $action, 'rows' => $rows, 'entities' => $entities, 'locks' => $locks, 'fingerprint' => $this->purger->fingerprint(), 'deletion' => $deletion];
            $token = $operations->seal($actor, $scope);

            return ['kind' => 'deleted-records', 'action' => $action, 'rows' => $rows, 'deletion' => $deletion, 'token' => $token];
        });
    }

    public function confirm(User $actor, array $scope, RecordBatchManager $operations): array
    {
        return $operations->execute($actor, $scope, function () use ($scope): int {
            $this->lock($scope['locks']);
            $this->verify($scope);
            $selected = [];
            foreach ($scope['rows'] as $row) {
                $record = $this->records->find($row['kind'], $row['id'], true);
                if ($record->removed_at === null) {
                    throw ValidationException::withMessages(['operation' => 'This record is no longer in Deleted Items.']);
                }
                $selected[$row['kind'].':'.$row['id']] = $record;
            }
            if ($scope['action'] === 'recover') {
                foreach ($selected as $record) {
                    foreach ($this->parents($record) as $key => $parent) {
                        if ($parent !== null && $parent->trashed() && ! (isset($selected[$key]) && ! $selected[$key]->archived_before_removal)) {
                            throw ValidationException::withMessages(['operation' => 'Restore or unarchive the parent record first.']);
                        }
                    }
                }
                foreach ($scope['rows'] as $row) {
                    $record = $selected[$row['kind'].':'.$row['id']];
                    DB::table(self::TABLES[$row['kind']])->where('id', $row['id'])->update(['removed_at' => null, 'deleted_at' => $record->archived_before_removal ? $record->deleted_at : null, 'archived_before_removal' => false, 'updated_at' => now()]);
                }
            } else {
                if ($scope['deletion']['blocked'] !== null) {
                    throw ValidationException::withMessages(['operation' => $scope['deletion']['blocked']]);
                }
                foreach ($scope['entities'] as $table => $ids) {
                    if ($table === 'locations') {
                        DB::table($table)->whereIn('id', $ids)->update(['parent_id' => null]);
                    }
                    DB::table($table)->whereIn('id', $ids)->delete();
                }
            }

            return count($scope['rows']);
        });
    }

    private function parentLocks(Model $record, array &$locks, array &$visited): void
    {
        $key = $record->getTable().':'.$record->id;
        if (isset($visited[$key])) {
            return;
        }
        $visited[$key] = true;
        foreach ($this->parents($record) as $parent) {
            if ($parent !== null) {
                $locks[$parent->getTable()] = array_values(array_unique([...($locks[$parent->getTable()] ?? []), $parent->id]));
                $this->parentLocks($parent, $locks, $visited);
            }
        }
    }

    private function parents(Model $record): array
    {
        return match (true) {
            $record instanceof Item => ['categories:'.$record->item_category_id => $record->category],
            $record instanceof Equipment => ['items:'.$record->item_id => $record->item, 'locations:'.$record->location_id => $record->location],
            $record instanceof Location => ['locations:'.$record->parent_id => $record->parent],
            default => [],
        };
    }
}
