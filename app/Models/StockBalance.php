<?php

namespace App\Models;

use App\QuantityFormatter;
use Database\Factories\StockBalanceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

#[Fillable(['item_id', 'location_id', 'quantity'])]
class StockBalance extends Model
{
    #[Scope]
    protected function withCountStatus(Builder $query): Builder
    {
        return $query->select('stock_balances.*')->selectRaw('quantity < minimum_quantity as below_minimum')->addSelect(['last_count_at' => StockCount::select('occurred_at')->whereColumn('item_id', 'stock_balances.item_id')->whereColumn('location_id', 'stock_balances.location_id')->latest('id')->limit(1)]);
    }

    #[Scope]
    protected function operational(Builder $query): Builder
    {
        return $query->whereHas('item', fn (Builder $query) => $query->whereNull('items.deleted_at')->where('is_active', true)->where('tracking_type', 'stock'))->whereHas('location', fn (Builder $query) => $query->whereNull('locations.deleted_at')->where('is_active', true));
    }

    #[Scope]
    protected function uncounted(Builder $query): Builder
    {
        return $query->whereNotExists(fn (\Illuminate\Database\Query\Builder $query) => $query->selectRaw('1')->from('stock_counts')->whereColumn('stock_counts.item_id', 'stock_balances.item_id')->whereColumn('stock_counts.location_id', 'stock_balances.location_id'));
    }

    /** @use HasFactory<StockBalanceFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::updating(function (StockBalance $balance): void {
            if ($balance->isDirty(['item_id', 'location_id'])) {
                throw new LogicException('A stock balance cannot be moved to another item or location.');
            }
        });

        static::deleting(function (StockBalance $balance): never {
            throw new LogicException('Stock balances cannot be deleted. Record an adjustment instead.');
        });
    }

    public function shortage(): string
    {
        if ($this->minimum_quantity === null) {
            return '0';
        }
        $shortage = max(0, (int) str_replace('.', '', $this->minimum_quantity) - (int) str_replace('.', '', $this->quantity));

        return QuantityFormatter::format(intdiv($shortage, 10000).'.'.str_pad((string) ($shortage % 10000), 4, '0', STR_PAD_LEFT));
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withTrashed();
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class)->withTrashed();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'minimum_quantity' => 'decimal:4',
        ];
    }
}
