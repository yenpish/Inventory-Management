<?php

namespace App;

use App\Models\Item;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\StockCount;
use App\Models\StockMovement;
use App\Models\StockTransfer;
use App\Models\User;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StockManager
{
    private const int QuantityScale = 10000;

    private const int MaximumQuantity = 999999999999999999;

    /** @return array{quantity: string, quantity_before: string, quantity_after: string, balance_snapshot: ?string} */
    public function previewIssue(Item $item, Location $location, mixed $quantity): array
    {
        if ($item->trashed() || ! $item->is_active || $item->tracking_type !== 'stock' || $location->trashed() || ! $location->is_active) {
            throw ValidationException::withMessages(['quantity' => 'Choose an active stock item and location.']);
        }
        $change = $this->parseQuantity($quantity);
        if ($change <= 0) {
            throw ValidationException::withMessages(['quantity' => 'Issue quantity must be greater than zero.']);
        }
        $balance = StockBalance::where('item_id', $item->id)->where('location_id', $location->id)->first();
        $before = $balance === null ? 0 : $this->parseQuantity($balance->quantity);

        return ['quantity' => $this->formatQuantity($change), 'quantity_before' => $this->formatQuantity($before), 'quantity_after' => $this->formatQuantity($this->balanceAfter($before, -$change)), 'balance_snapshot' => $balance === null ? null : hash('sha256', json_encode($balance->getAttributes(), JSON_THROW_ON_ERROR))];
    }

    /** @return array{quantity: string, quantity_before: string, quantity_after: string, balance_snapshot: ?string} */
    public function previewReceipt(Item $item, Location $location, mixed $quantity): array
    {
        if ($item->trashed() || ! $item->is_active || $item->tracking_type !== 'stock' || $location->trashed() || ! $location->is_active) {
            throw ValidationException::withMessages(['quantity' => 'Choose an active stock item and location.']);
        }
        $change = $this->parseQuantity($quantity);
        if ($change <= 0) {
            throw ValidationException::withMessages(['quantity' => 'Receipt quantity must be greater than zero.']);
        }
        $balance = StockBalance::where('item_id', $item->id)->where('location_id', $location->id)->first();
        $before = $balance === null ? 0 : $this->parseQuantity($balance->quantity);

        return ['quantity' => $this->formatQuantity($change), 'quantity_before' => $this->formatQuantity($before), 'quantity_after' => $this->formatQuantity($this->balanceAfter($before, $change)), 'balance_snapshot' => $balance === null ? null : hash('sha256', json_encode($balance->getAttributes(), JSON_THROW_ON_ERROR))];
    }

    public function setMinimum(Item $item, Location $location, mixed $minimum, ?string $expectedMinimum): StockBalance
    {
        $threshold = $minimum === null ? null : $this->formatQuantity($this->parseCountQuantity($minimum, 'minimum_quantity'));

        return DB::transaction(function () use ($item, $location, $threshold, $expectedMinimum): StockBalance {
            $lockedItem = Item::withTrashed()->whereKey($item->id)->lockForUpdate()->firstOrFail();
            $lockedLocation = Location::withTrashed()->whereKey($location->id)->lockForUpdate()->firstOrFail();
            if ($lockedItem->trashed() || ! $lockedItem->is_active || $lockedItem->tracking_type !== 'stock' || $lockedLocation->trashed() || ! $lockedLocation->is_active) {
                throw ValidationException::withMessages(['minimum_quantity' => 'Choose an active stock item and location.']);
            }
            $balance = StockBalance::where('item_id', $item->id)->where('location_id', $location->id)->lockForUpdate()->first();
            if ($balance?->minimum_quantity !== $expectedMinimum) {
                throw ValidationException::withMessages(['minimum_quantity' => 'The minimum changed. Check the current value and save again.']);
            }
            if ($balance === null && $threshold === null) {
                throw ValidationException::withMessages(['minimum_quantity' => 'Enter a minimum for this new stock position.']);
            }
            $balance ??= new StockBalance(['item_id' => $item->id, 'location_id' => $location->id, 'quantity' => '0.0000']);
            $balance->minimum_quantity = $threshold;
            $balance->save();

            return $balance;
        }, attempts: 3);
    }

    /** @return array<string, string|null> */
    public function previewCount(Item $item, Location $location, mixed $counted, mixed $minimum): array
    {
        if ($item->trashed() || ! $item->is_active || $item->tracking_type !== 'stock' || $location->trashed() || ! $location->is_active) {
            throw ValidationException::withMessages(['item_id' => 'Choose an active stock item and location.']);
        }
        $quantity = $this->parseCountQuantity($counted, 'counted_quantity');
        $threshold = $minimum === null ? null : $this->parseCountQuantity($minimum, 'minimum_quantity');
        $recorded = $this->parseQuantity(StockBalance::where('item_id', $item->id)->where('location_id', $location->id)->value('quantity') ?? '0');

        return ['recorded_quantity' => $this->formatQuantity($recorded), 'counted_quantity' => $this->formatQuantity($quantity), 'difference' => $this->formatQuantity($quantity - $recorded), 'minimum_quantity' => $threshold === null ? null : $this->formatQuantity($threshold)];
    }

    public function count(Item $item, Location $location, mixed $counted, mixed $expected, mixed $minimum, string $reason, User $actor, string $submissionKey): StockCount
    {
        if (! Str::isUuid($submissionKey)) {
            throw ValidationException::withMessages(['submission_key' => 'Open a new stock count form.']);
        }
        if (trim($reason) === '' || mb_strlen($reason) > 1000) {
            throw ValidationException::withMessages(['reason' => 'A count reason is required (up to 1000 characters).']);
        }
        $identity = ['item_id' => $item->id, 'location_id' => $location->id, 'user_id' => $actor->id, 'counted_quantity' => $this->formatQuantity($this->parseCountQuantity($counted, 'counted_quantity')), 'recorded_quantity' => $this->formatQuantity($this->parseCountQuantity($expected, 'expected_quantity')), 'minimum_quantity' => $minimum === null ? null : $this->formatQuantity($this->parseCountQuantity($minimum, 'minimum_quantity')), 'reason' => trim($reason)];
        $key = strtolower($submissionKey);
        try {
            return DB::transaction(function () use ($item, $location, $counted, $minimum, $identity, $actor, $key): StockCount {
                $lockedItem = Item::withTrashed()->whereKey($item->id)->lockForUpdate()->firstOrFail();
                $lockedLocation = Location::withTrashed()->whereKey($location->id)->lockForUpdate()->firstOrFail();
                if (($previous = $this->previousCount($key, $identity)) !== null) {
                    return $previous;
                }
                $preview = $this->previewCount($lockedItem, $lockedLocation, $counted, $minimum);
                if ($preview['recorded_quantity'] !== $identity['recorded_quantity']) {
                    throw ValidationException::withMessages(['counted_quantity' => 'Recorded stock changed. Review the count again.']);
                }
                $at = CarbonImmutable::now('UTC');
                $movement = $preview['difference'] === '0.0000' ? null : $this->adjust($lockedItem, $lockedLocation, $preview['difference'], $actor, $identity['reason'], occurredAt: $at);
                $balance = StockBalance::firstOrNew(['item_id' => $item->id, 'location_id' => $location->id]);
                $balance->quantity = $preview['counted_quantity'];
                $balance->minimum_quantity = $preview['minimum_quantity'];
                $balance->save();
                $count = new StockCount;
                foreach ($identity as $field => $value) {
                    $count->{$field} = $value;
                }
                $count->submission_key = $key;
                $count->difference = $preview['difference'];
                $count->movement_id = $movement?->id;
                $count->occurred_at = $at;
                $count->save();

                return $count;
            }, attempts: 3);
        } catch (UniqueConstraintViolationException $exception) {
            if (($previous = $this->previousCount($key, $identity)) !== null) {
                return $previous;
            }
            throw $exception;
        }
    }

    /** @param array<string, int|string|null> $identity */
    private function previousCount(string $key, array $identity): ?StockCount
    {
        $count = StockCount::where('submission_key', $key)->first();
        if ($count !== null) {
            foreach ($identity as $field => $value) {
                if ($count->getAttribute($field) !== $value) {
                    throw ValidationException::withMessages(['submission_key' => 'This submission was used for different count details. Open a new count form.']);
                }
            }
        }

        return $count;
    }

    private function parseCountQuantity(mixed $quantity, string $field): int
    {
        try {
            $scaled = $this->parseQuantity($quantity);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages([$field => 'Use up to 14 whole digits and 4 decimal places.']);
        }
        if ($scaled < 0) {
            throw ValidationException::withMessages([$field => 'Quantity cannot be negative.']);
        }

        return $scaled;
    }

    public function transfer(Item $item, Location $from, Location $to, mixed $quantity, string $reason, ?string $reference, User $actor, string $submissionKey): StockTransfer
    {
        $scaled = $this->parseQuantity($quantity);
        if ($scaled <= 0 || $from->id === $to->id) {
            throw ValidationException::withMessages(['quantity' => 'Use a positive quantity and different source and destination.']);
        }
        if (! Str::isUuid($submissionKey) || trim($reason) === '' || mb_strlen($reason) > 1000 || ($reference !== null && mb_strlen($reference) > 255)) {
            throw ValidationException::withMessages(['reason' => 'A valid submission and transfer reason are required.']);
        }
        $key = strtolower($submissionKey);
        $identity = ['item_id' => $item->id, 'from_location_id' => $from->id, 'to_location_id' => $to->id, 'user_id' => $actor->id, 'quantity' => $this->formatQuantity($scaled), 'reason' => trim($reason), 'reference' => $reference];
        try {
            return DB::transaction(function () use ($item, $from, $to, $actor, $identity, $key): StockTransfer {
                $lockedItem = Item::withTrashed()->whereKey($item->id)->lockForUpdate()->firstOrFail();
                $locations = Location::withTrashed()->whereIn('id', [$from->id, $to->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                if (($previous = $this->previousTransfer($key, $identity)) !== null) {
                    return $previous;
                }
                $at = CarbonImmutable::now('UTC');
                $issue = $this->issue($lockedItem, $locations->get($from->id) ?? $from, $identity['quantity'], $actor, $identity['reason'], $identity['reference'], $at);
                $receipt = $this->receive($lockedItem, $locations->get($to->id) ?? $to, $identity['quantity'], $actor, $identity['reason'], $identity['reference'], $at);
                $transfer = new StockTransfer;
                foreach ($identity as $field => $value) {
                    $transfer->{$field} = $value;
                }
                $transfer->submission_key = $key;
                $transfer->issue_movement_id = $issue->id;
                $transfer->receipt_movement_id = $receipt->id;
                $transfer->occurred_at = $at;
                $transfer->save();

                return $transfer;
            }, attempts: 3);
        } catch (UniqueConstraintViolationException $exception) {
            if (($previous = $this->previousTransfer($key, $identity)) !== null) {
                return $previous;
            }
            throw $exception;
        }
    }

    /** @param array<string, int|string|null> $identity */
    private function previousTransfer(string $key, array $identity): ?StockTransfer
    {
        $transfer = StockTransfer::where('submission_key', $key)->first();
        if ($transfer !== null) {
            foreach ($identity as $field => $value) {
                if ($transfer->getAttribute($field) !== $value) {
                    throw ValidationException::withMessages(['submission_key' => 'This submission was used for different transfer details. Open a new form.']);
                }
            }
        }

        return $transfer;
    }

    public function receive(
        Item $item,
        Location $location,
        mixed $quantity,
        ?User $user = null,
        ?string $reason = null,
        ?string $reference = null,
        ?DateTimeInterface $occurredAt = null,
        ?string $submissionKey = null,
    ): StockMovement {
        return $this->record('receipt', $item, $location, $quantity, $user, $reason, $reference, $occurredAt, $submissionKey);
    }

    public function issue(
        Item $item,
        Location $location,
        mixed $quantity,
        ?User $user = null,
        ?string $reason = null,
        ?string $reference = null,
        ?DateTimeInterface $occurredAt = null,
        ?string $submissionKey = null,
    ): StockMovement {
        return $this->record('issue', $item, $location, $quantity, $user, $reason, $reference, $occurredAt, $submissionKey);
    }

    public function adjust(
        Item $item,
        Location $location,
        mixed $quantity,
        ?User $user = null,
        ?string $reason = null,
        ?string $reference = null,
        ?DateTimeInterface $occurredAt = null,
        ?string $submissionKey = null,
    ): StockMovement {
        return $this->record('adjustment', $item, $location, $quantity, $user, $reason, $reference, $occurredAt, $submissionKey);
    }

    private function record(
        string $type,
        Item $item,
        Location $location,
        mixed $quantity,
        ?User $user,
        ?string $reason,
        ?string $reference,
        ?DateTimeInterface $occurredAt,
        ?string $submissionKey,
    ): StockMovement {
        $change = $this->parseQuantity($quantity);

        if ($change === 0 || ($type !== 'adjustment' && $change < 0)) {
            throw ValidationException::withMessages(['quantity' => 'Quantity must be non-zero and positive for receipts and issues.']);
        }

        $reason = $reason === null ? null : trim($reason);

        if ($type === 'adjustment' && ($reason === null || $reason === '')) {
            throw ValidationException::withMessages(['reason' => 'An adjustment requires a reason.']);
        }

        if ($reference !== null && mb_strlen($reference) > 255) {
            throw ValidationException::withMessages(['reference' => 'The reference must not exceed 255 characters.']);
        }

        if ($reason !== null && strlen($reason) > 65535) {
            throw ValidationException::withMessages(['reason' => 'The reason must not exceed 65535 bytes.']);
        }

        if ($user !== null && (! $user->exists || $user->getKey() === null)) {
            throw ValidationException::withMessages(['user_id' => 'The responsible user must exist.']);
        }

        if ($type === 'issue') {
            $change = -$change;
        }

        $occurredAt = $occurredAt === null ? CarbonImmutable::now('UTC') : CarbonImmutable::instance($occurredAt)->utc();

        if ($submissionKey !== null && ! Str::isUuid($submissionKey)) {
            throw ValidationException::withMessages(['submission_key' => 'Invalid submission. Please open a new stock form.']);
        }
        $identity = [
            'item_id' => $item->getKey(), 'location_id' => $location->getKey(),
            'user_id' => $user?->getKey(), 'type' => $type,
            'quantity_change' => $this->formatQuantity($change),
            'reason' => $reason === '' ? null : $reason, 'reference' => $reference,
        ];
        try {
            return DB::transaction(function () use ($type, $item, $location, $change, $user, $reason, $reference, $occurredAt, $submissionKey, $identity): StockMovement {
                $lockedItem = Item::withTrashed()->whereKey($item->getKey())->lockForUpdate()->first();
                $lockedLocation = Location::withTrashed()->whereKey($location->getKey())->lockForUpdate()->first();

                if ($submissionKey !== null && ($previous = $this->previousSubmission($submissionKey, $identity)) !== null) {
                    return $previous;
                }

                if ($lockedItem === null || $lockedItem->trashed() || ! $lockedItem->is_active || $lockedItem->tracking_type !== 'stock') {
                    throw ValidationException::withMessages(['item_id' => 'An active, unarchived stock item is required.']);
                }

                if ($lockedLocation === null || $lockedLocation->trashed() || ! $lockedLocation->is_active) {
                    throw ValidationException::withMessages(['location_id' => 'An active, unarchived location is required.']);
                }

                $balance = StockBalance::query()
                    ->where('item_id', $lockedItem->id)
                    ->where('location_id', $lockedLocation->id)
                    ->lockForUpdate()
                    ->first();

                $before = $balance === null ? 0 : $this->parseQuantity($balance->quantity);
                $after = $this->balanceAfter($before, $change);

                $balance ??= new StockBalance(['item_id' => $lockedItem->id, 'location_id' => $lockedLocation->id]);
                $balance->quantity = $this->formatQuantity($after);
                $balance->save();

                return StockMovement::create([
                    'submission_key' => $submissionKey,
                    'item_id' => $lockedItem->id,
                    'location_id' => $lockedLocation->id,
                    'user_id' => $user?->getKey(),
                    'type' => $type,
                    'quantity_change' => $this->formatQuantity($change),
                    'quantity_before' => $this->formatQuantity($before),
                    'quantity_after' => $this->formatQuantity($after),
                    'occurred_at' => $occurredAt,
                    'reason' => $reason === '' ? null : $reason,
                    'reference' => $reference,
                ]);
            }, attempts: 3);
        } catch (UniqueConstraintViolationException $exception) {
            if ($submissionKey !== null && ($previous = $this->previousSubmission($submissionKey, $identity)) !== null) {
                return $previous;
            }
            throw $exception;
        }
    }

    /** @param array<string, int|string|null> $identity */
    private function previousSubmission(string $key, array $identity): ?StockMovement
    {
        $movement = StockMovement::where('submission_key', $key)->first();
        if ($movement === null) {
            return null;
        }
        foreach ($identity as $field => $value) {
            if ($movement->getAttribute($field) !== $value) {
                throw ValidationException::withMessages(['submission_key' => 'This submission was already used for different details. Open a new stock form.']);
            }
        }

        return $movement;
    }

    private function parseQuantity(mixed $quantity): int
    {
        if ((! is_string($quantity) && ! is_int($quantity))
            || ! preg_match('/\\A(-?)([0-9]{1,14})(?:\\.([0-9]{1,4}))?\\z/', (string) $quantity, $matches)) {
            throw ValidationException::withMessages(['quantity' => 'Use an integer or decimal string with up to 14 integer digits and 4 decimal places.']);
        }

        $scaled = (int) $matches[2] * self::QuantityScale
            + (int) str_pad($matches[3] ?? '', 4, '0');

        return $matches[1] === '-' ? -$scaled : $scaled;
    }

    private function balanceAfter(int $before, int $change): int
    {
        $after = $before + $change;
        if ($after < 0) {
            throw ValidationException::withMessages(['quantity' => 'Insufficient stock at this location.']);
        }
        if ($after > self::MaximumQuantity) {
            throw ValidationException::withMessages(['quantity' => 'The resulting balance exceeds the supported quantity range.']);
        }

        return $after;
    }

    private function formatQuantity(int $quantity): string
    {
        $absolute = abs($quantity);

        return ($quantity < 0 ? '-' : '').intdiv($absolute, self::QuantityScale)
            .'.'.str_pad((string) ($absolute % self::QuantityScale), 4, '0', STR_PAD_LEFT);
    }
}
