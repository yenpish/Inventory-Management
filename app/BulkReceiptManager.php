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
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

class BulkReceiptManager
{
    public const int MaximumRows = 100;

    public const int MaximumBytes = 262144;

    public function __construct(private StockManager $stock, private RecordBatchManager $operations) {}

    public function preview(string $csv, User $actor, string $submissionKey): array
    {
        abort_unless(Str::isUuid($submissionKey), 422);
        $submissionKey = strtolower($submissionKey);
        if (strlen($csv) > self::MaximumBytes || ! mb_check_encoding($csv, 'UTF-8') || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $csv)) {
            return $this->review([], ['Use a UTF-8 CSV of 256 KB or smaller, without binary or control characters.']);
        }
        $csv = str_starts_with($csv, "\xEF\xBB\xBF") ? substr($csv, 3) : $csv;
        $stream = fopen('php://memory', 'r+');
        try {
            fwrite($stream, $csv);
            rewind($stream);
            $header = fgetcsv($stream, separator: ',', enclosure: '"', escape: '');
            $headerEnd = ftell($stream);
            $header = $header === false ? [] : array_map(fn (?string $field): string => strtolower(trim($field ?? '')), $header);
            if (! $this->validRecord(substr($csv, 0, $headerEnd)) || count($header) !== count(array_unique($header)) || array_diff(['item_code', 'location_code', 'quantity'], $header) !== [] || array_diff($header, ['item_code', 'location_code', 'quantity', 'reference']) !== []) {
                return $this->review([], ['Use headers item_code, location_code, quantity and optionally reference. Each header must appear once.']);
            }
            $rows = [];
            $fileErrors = [];
            $number = 1;
            while (($start = ftell($stream)) < strlen($csv) && ($fields = fgetcsv($stream, separator: ',', enclosure: '"', escape: '')) !== false) {
                $number++;
                $raw = substr($csv, $start, ftell($stream) - $start);
                if (trim($raw) === '') {
                    continue;
                }
                if (count($rows) === self::MaximumRows) {
                    $fileErrors[] = 'Use at most 100 data rows per CSV.';
                    break;
                }
                $data = count($fields) === count($header) ? array_combine($header, $fields) : [];
                $rows[] = ['row' => $number, 'item_code' => trim($data['item_code'] ?? ''), 'location_code' => trim($data['location_code'] ?? ''), 'quantity' => trim($data['quantity'] ?? ''), 'reference' => filled(trim($data['reference'] ?? '')) ? trim($data['reference']) : null, 'errors' => count($fields) !== count($header) || ! $this->validRecord($raw) ? ['Malformed CSV row. Check its columns and quotation marks.'] : []];
            }
        } finally {
            fclose($stream);
        }
        if ($rows === []) {
            return $this->review([], ['Add at least one receipt row below the header.']);
        }
        $items = Item::withTrashed()->whereIn('code', array_column($rows, 'item_code'))->get()->keyBy('code');
        $locations = Location::withTrashed()->whereIn('code', array_column($rows, 'location_code'))->get()->keyBy('code');
        $seen = [];
        foreach ($rows as $index => &$row) {
            $item = $items->get($row['item_code']);
            $location = $locations->get($row['location_code']);
            $row['item_id'] = $item?->id;
            $row['location_id'] = $location?->id;
            if ($row['item_code'] === '' || mb_strlen($row['item_code']) > 255 || $item === null) {
                $row['errors'][] = 'Item code not found. Use the exact saved code.';
            } elseif ($item->trashed() || ! $item->is_active || $item->tracking_type !== 'stock') {
                $row['errors'][] = 'Use an active, unarchived stock item. Equipment is registered separately.';
            }
            if ($row['location_code'] === '' || mb_strlen($row['location_code']) > 255 || $location === null) {
                $row['errors'][] = 'Location code not found. Use the exact saved code.';
            } elseif ($location->trashed() || ! $location->is_active) {
                $row['errors'][] = 'Use an active, unarchived location.';
            }
            if ($row['reference'] !== null && mb_strlen($row['reference']) > 255) {
                $row['errors'][] = 'Reference must be 255 characters or fewer.';
            }
            if ($row['item_code'] !== '' && $row['location_code'] !== '') {
                $position = $row['item_code']."\0".$row['location_code'];
                if (isset($seen[$position])) {
                    $row['errors'][] = 'Duplicate item/location position in this CSV.';
                    $rows[$seen[$position]]['errors'][] = 'Duplicate item/location position in this CSV.';
                } else {
                    $seen[$position] = $index;
                }
            }
            if ($row['errors'] === []) {
                try {
                    $row = [...$row, ...$this->stock->previewReceipt($item, $location, $row['quantity']), 'item_snapshot' => $this->snapshot($item), 'location_snapshot' => $this->snapshot($location)];
                } catch (ValidationException $exception) {
                    $row['errors'] = Arr::flatten($exception->errors());
                }
            }
        }
        unset($row);
        $review = $this->review($rows, $fileErrors);
        if ($review['errorCount'] === 0 && $fileErrors === []) {
            $scopeRows = array_map(fn (array $row): array => Arr::except($row, ['errors']), $rows);
            $details = ['purpose' => 'bulk-receipt', 'batch' => $submissionKey, 'rows' => $scopeRows];
            $previous = DB::table('record_operations')->where('id', $submissionKey)->first();
            if ($previous !== null) {
                if ((int) $previous->user_id !== $actor->id || $previous->payload_hash !== hash('sha256', json_encode($this->identity($details), JSON_THROW_ON_ERROR))) {
                    $review['fileErrors'][] = 'This upload was already received with different details. Open Bulk receive to start a new batch.';
                } else {
                    $review['completedBatch'] = $submissionKey;
                }
            } else {
                $review['token'] = $this->operations->seal($actor, $details);
            }
        }

        return $review;
    }

    public function confirm(User $actor, array $scope): array
    {
        abort_unless(($scope['purpose'] ?? null) === 'bulk-receipt' && count($scope['rows'] ?? []) > 0 && count($scope['rows']) <= self::MaximumRows, 422);

        return $this->operations->execute($actor, $this->identity($scope), function () use ($actor, $scope): int {
            $items = Item::withTrashed()->whereIn('id', array_column($scope['rows'], 'item_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $locations = Location::withTrashed()->whereIn('id', array_column($scope['rows'], 'location_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $errors = [];
            foreach ($scope['rows'] as $index => $row) {
                $item = $items->get($row['item_id']);
                $location = $locations->get($row['location_id']);
                if ($item === null || $this->snapshot($item) !== $row['item_snapshot']) {
                    $errors['rows.'.$index][] = 'Item changed. Upload and review the CSV again.';
                }
                if ($location === null || $this->snapshot($location) !== $row['location_snapshot']) {
                    $errors['rows.'.$index][] = 'Location changed. Upload and review the CSV again.';
                }
                $balance = StockBalance::where('item_id', $row['item_id'])->where('location_id', $row['location_id'])->lockForUpdate()->first();
                if (($balance === null ? null : $this->snapshot($balance)) !== $row['balance_snapshot']) {
                    $errors['rows.'.$index][] = 'Stock position changed. Upload and review the CSV again.';
                }
            }
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }
            $occurredAt = now('UTC');
            foreach ($scope['rows'] as $index => $row) {
                try {
                    $this->stock->receive($items[$row['item_id']], $locations[$row['location_id']], $row['quantity'], $actor, 'Bulk CSV receipt '.$scope['batch'], $row['reference'], occurredAt: $occurredAt, submissionKey: $this->rowKey($scope['batch'], $index));
                } catch (ValidationException $exception) {
                    throw ValidationException::withMessages(['rows.'.$index => Arr::flatten($exception->errors())]);
                }
            }

            return count($scope['rows']);
        });
    }

    public function rejected(array $scope, array $errors): array
    {
        $rows = $scope['rows'];
        foreach ($rows as $index => &$row) {
            $row['errors'] = $errors['rows.'.$index] ?? [];
        }
        unset($row);

        return $this->review($rows, Arr::flatten(array_filter($errors, fn (string $key): bool => ! str_starts_with($key, 'rows.'), ARRAY_FILTER_USE_KEY)));
    }

    public function receipts(string $batch): Collection
    {
        $operation = DB::table('record_operations')->where('id', $batch)->first();
        abort_unless($operation !== null && $operation->record_count >= 1 && $operation->record_count <= self::MaximumRows, 404);
        $keys = array_map(fn (int $index): string => $this->rowKey($batch, $index), range(0, $operation->record_count - 1));
        $receipts = StockMovement::with(['item', 'location', 'user'])->whereIn('submission_key', $keys)->where('type', 'receipt')->orderBy('id')->get();
        abort_unless($receipts->count() === $operation->record_count && $receipts->every(fn (StockMovement $receipt): bool => (int) $receipt->user_id === (int) $operation->user_id), 404);

        return $receipts;
    }

    private function review(array $rows, array $fileErrors = []): array
    {
        $items = Item::withTrashed()->whereIn('id', array_filter(array_column($rows, 'item_id')))->get()->keyBy('id');
        $locations = Location::withTrashed()->whereIn('id', array_filter(array_column($rows, 'location_id')))->get()->keyBy('id');
        $positions = [];
        foreach ($rows as &$row) {
            $row['errors'] = array_values(array_unique($row['errors']));
            $row['item_name'] = $items->get($row['item_id'] ?? null)?->name;
            $row['unit'] = $items->get($row['item_id'] ?? null)?->unit_of_measure;
            $row['location_name'] = $locations->get($row['location_id'] ?? null)?->name;
            if ($row['item_code'] !== '' && $row['location_code'] !== '') {
                $positions[$row['item_code']."\0".$row['location_code']] = true;
            }
        }
        unset($row);
        $valid = count(array_filter($rows, fn (array $row): bool => $row['errors'] === []));

        return ['rows' => $rows, 'fileErrors' => $fileErrors, 'validCount' => $valid, 'errorCount' => count($rows) - $valid, 'positionCount' => count($positions), 'token' => null, 'completedBatch' => null];
    }

    /** Keep receipt identity stable across upload refreshes; snapshots guard the first commit. */
    private function identity(array $scope): array
    {
        return ['purpose' => 'bulk-receipt', 'key' => $scope['batch'], 'rows' => array_map(fn (array $row): array => Arr::only($row, ['item_id', 'location_id', 'quantity', 'reference']), $scope['rows'])];
    }

    private function validRecord(string $record): bool
    {
        $field = '(?:"(?:[^"]|"")*"|[^",\r\n]*)';

        return preg_match('/\A'.$field.'(?:,'.$field.')*(?:\r\n|\n)?\z/', $record) === 1;
    }

    private function snapshot(Model $model): string
    {
        return hash('sha256', json_encode($model->getAttributes(), JSON_THROW_ON_ERROR));
    }

    private function rowKey(string $batch, int $index): string
    {
        return Uuid::uuid5($batch, 'receipt-'.$index)->toString();
    }
}
