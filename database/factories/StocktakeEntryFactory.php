<?php

namespace Database\Factories;

use App\Models\Item;
use App\Models\StockCount;
use App\Models\Stocktake;
use App\StockManager;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class StocktakeEntryFactory extends Factory
{
    public function definition(): array
    {
        return [
            'stocktake_id' => Stocktake::factory(),
            'stock_count_id' => function (array $attributes): int {
                $session = Stocktake::findOrFail($attributes['stocktake_id']);

                return app(StockManager::class)->count(Item::factory()->create(['tracking_type' => 'stock']), $session->location, '0', '0', null, 'Fictional stocktake observation', $session->user, (string) Str::uuid())->id;
            },
            'item_id' => fn (array $attributes): int => StockCount::findOrFail($attributes['stock_count_id'])->item_id,
        ];
    }
}
