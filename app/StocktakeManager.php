<?php

namespace App;

use App\Models\Item;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\Stocktake;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StocktakeManager
{
    public function __construct(private StockManager $stock, private RecordBatchManager $operations) {}

    public function preview(Location $location, array $counts, string $reason): array
    {
        if ($location->trashed() || ! $location->is_active) {
            throw ValidationException::withMessages(['location_id' => 'Choose an active location.']);
        }
        $rows = [];
        ksort($counts, SORT_NUMERIC);
        foreach ($counts as $id => $quantity) {
            if (! ctype_digit((string) $id) || (int) $id < 1 || (string) (int) $id !== (string) $id) {
                throw ValidationException::withMessages(['counts' => 'Use valid stock position identifiers.']);
            }
            if ($quantity === null || $quantity === '') {
                continue;
            }
            $balance = StockBalance::with('item')->where('item_id', $id)->where('location_id', $location->id)->first();
            if ($balance === null) {
                throw ValidationException::withMessages(['counts' => 'Choose only stock positions held at this location.']);
            }
            $observation = $this->stock->previewCount($balance->item, $location, $quantity, $balance->minimum_quantity);
            $rows[] = [...$observation, 'item_id' => $balance->item_id, 'name' => $balance->item->name, 'code' => $balance->item->code, 'unit' => $balance->item->unit_of_measure];
        }
        if ($rows === []) {
            throw ValidationException::withMessages(['counts' => 'Enter at least one physical count. Blank items remain uncounted.']);
        }

        return ['purpose' => 'stocktake', 'location_id' => $location->id, 'location_name' => $location->name, 'reason' => trim($reason), 'rows' => $rows];
    }

    public function confirm(User $actor, array $scope): ?Stocktake
    {
        $this->operations->execute($actor, $scope, function () use ($actor, $scope): int {
            $items = Item::withTrashed()->whereIn('id', array_column($scope['rows'], 'item_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $location = Location::withTrashed()->whereKey($scope['location_id'])->lockForUpdate()->firstOrFail();
            $session = Stocktake::create(['submission_key' => $scope['key'], 'location_id' => $location->id, 'user_id' => $actor->id, 'reason' => $scope['reason'], 'completed_at' => now()]);
            foreach ($scope['rows'] as $row) {
                $item = $items->get($row['item_id']);
                $balance = StockBalance::where('item_id', $row['item_id'])->where('location_id', $location->id)->lockForUpdate()->first();
                if ($item === null || $balance === null || $balance->quantity !== $row['recorded_quantity'] || $balance->minimum_quantity !== $row['minimum_quantity']) {
                    throw ValidationException::withMessages(['counts' => 'Stock or minimums changed after review. Nothing saved. Review the whole stocktake again.']);
                }
                $count = $this->stock->count($item, $location, $row['counted_quantity'], $row['recorded_quantity'], $row['minimum_quantity'], $scope['reason'], $actor, (string) Str::uuid());
                $session->entries()->create(['stock_count_id' => $count->id, 'item_id' => $item->id]);
            }

            return count($scope['rows']);
        });

        return Stocktake::where('submission_key', $scope['key'])->first();
    }
}
