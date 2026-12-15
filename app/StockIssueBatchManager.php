<?php

namespace App;

use App\Models\Item;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

class StockIssueBatchManager
{
    public function __construct(private StockManager $stock, private RecordBatchManager $operations) {}

    public function preview(User $actor, array $data): array
    {
        $data = [
            'submission_key' => strtolower($data['submission_key']),
            'location_id' => (int) $data['location_id'],
            'reference' => filled($data['reference'] ?? null) ? trim($data['reference']) : null,
            'reason' => filled($data['reason'] ?? null) ? trim($data['reason']) : null,
            'rows' => array_map(fn (array $row): array => ['item_id' => (int) $row['item_id'], 'quantity' => $row['quantity']], $data['rows']),
        ];
        $scope = ['purpose' => 'stock-issue-batch', 'batch' => $data['submission_key'], 'data' => $data];
        $previous = DB::table('record_operations')->where('id', $scope['batch'])->first();
        if ($previous !== null) {
            if ((int) $previous->user_id !== $actor->id || $previous->payload_hash !== hash('sha256', json_encode($this->identity($scope), JSON_THROW_ON_ERROR))) {
                throw ValidationException::withMessages(['submission_key' => 'This form was already used with different details. Open a new Issue form.']);
            }

            return ['completedBatch' => $scope['batch']];
        }
        $location = Location::withTrashed()->findOrFail($data['location_id']);
        $items = Item::withTrashed()->whereIn('id', array_column($data['rows'], 'item_id'))->get()->keyBy('id');
        $rows = [];
        $errors = [];
        foreach ($data['rows'] as $index => $row) {
            $item = $items->get($row['item_id']);
            try {
                if ($item === null) {
                    throw ValidationException::withMessages(['item_id' => 'Stock item no longer exists.']);
                }
                $rows[] = [...$row, ...$this->stock->previewIssue($item, $location, $row['quantity']), 'item_snapshot' => $this->snapshot($item)];
            } catch (ValidationException $exception) {
                $errors['rows.'.$index.'.quantity'] = Arr::flatten($exception->errors());
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
        $scope = [...$scope, 'rows' => $rows, 'location_snapshot' => $this->snapshot($location)];

        return ['completedBatch' => null, 'scope' => $scope, 'items' => $items, 'location' => $location, 'token' => $this->operations->seal($actor, $scope)];
    }

    public function confirm(User $actor, array $scope): array
    {
        $this->assertPurpose($scope);

        return $this->operations->execute($actor, $this->identity($scope), function () use ($actor, $scope): int {
            $items = Item::withTrashed()->whereIn('id', array_column($scope['rows'], 'item_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $location = Location::withTrashed()->whereKey($scope['data']['location_id'])->lockForUpdate()->first();
            if ($location === null || $this->snapshot($location) !== $scope['location_snapshot']) {
                throw ValidationException::withMessages(['location_id' => 'Location changed. Review the issue again.']);
            }
            $balances = StockBalance::where('location_id', $location->id)->whereIn('item_id', array_column($scope['rows'], 'item_id'))->orderBy('item_id')->lockForUpdate()->get()->keyBy('item_id');
            $errors = [];
            foreach ($scope['rows'] as $index => $row) {
                $item = $items->get($row['item_id']);
                $balance = $balances->get($row['item_id']);
                if ($item === null || $this->snapshot($item) !== $row['item_snapshot'] || ($balance === null ? null : $this->snapshot($balance)) !== $row['balance_snapshot']) {
                    $errors['rows.'.$index.'.quantity'] = 'Item or stock changed. Review the issue again.';
                } else {
                    try {
                        $this->stock->previewIssue($item, $location, $row['quantity']);
                    } catch (ValidationException $exception) {
                        $errors['rows.'.$index.'.quantity'] = Arr::flatten($exception->errors());
                    }
                }
            }
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }
            $at = now('UTC');
            foreach ($scope['rows'] as $index => $row) {
                $this->stock->issue($items[$row['item_id']], $location, $row['quantity'], $actor, 'Multiple-item issue '.$scope['batch'].($scope['data']['reason'] === null ? '' : "\n".$scope['data']['reason']), $scope['data']['reference'], occurredAt: $at, submissionKey: $this->rowKey($scope['batch'], $index));
            }

            return count($scope['rows']);
        });
    }

    public function assertPurpose(array $scope): void
    {
        abort_unless(($scope['purpose'] ?? null) === 'stock-issue-batch' && count($scope['rows'] ?? []) >= 1 && count($scope['rows']) <= 100, 422);
    }

    public function movements(string $batch): Collection
    {
        $operation = DB::table('record_operations')->where('id', $batch)->first();
        abort_unless($operation !== null && $operation->record_count >= 1 && $operation->record_count <= 100, 404);
        $keys = array_map(fn (int $index): string => $this->rowKey($batch, $index), range(0, $operation->record_count - 1));
        $movements = StockMovement::with(['item', 'location', 'user'])->whereIn('submission_key', $keys)->where('type', 'issue')->orderBy('id')->get();
        abort_unless($movements->count() === $operation->record_count && $movements->every(fn (StockMovement $movement): bool => (int) $movement->user_id === (int) $operation->user_id), 404);

        return $movements;
    }

    private function identity(array $scope): array
    {
        return ['purpose' => 'stock-issue-batch', 'key' => $scope['batch'], 'data' => $scope['data']];
    }

    private function snapshot(Model $model): string
    {
        return hash('sha256', json_encode($model->getAttributes(), JSON_THROW_ON_ERROR));
    }

    private function rowKey(string $batch, int $index): string
    {
        return Uuid::uuid5($batch, 'issue-'.$index)->toString();
    }
}
