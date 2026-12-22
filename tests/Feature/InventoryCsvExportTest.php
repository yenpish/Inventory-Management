<?php

use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\User;
use App\StockManager;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    expect(config('database.default'))->toBe('sqlite');
    expect(array_keys(config('database.connections')))->toBe(['sqlite']);
    expect(DB::connection()->getDatabaseName())->toBe(':memory:');
    $this->artisan('migrate', ['--database' => 'sqlite', '--no-interaction' => true])->assertSuccessful();
});

/** @return list<array<string, string>> */
function inventoryCsvRows(TestResponse $response): array
{
    $response->assertOk()->assertStreamed()->assertHeader('Content-Type', 'text/csv; charset=UTF-8')->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($response->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');
    $content = $response->streamedContent();
    expect($content)->toStartWith("\xEF\xBB\xBF");
    $stream = fopen('php://temp', 'w+');
    fwrite($stream, substr($content, 3));
    rewind($stream);
    $headings = fgetcsv($stream, escape: '');
    $rows = [];
    while (($row = fgetcsv($stream, escape: '')) !== false) {
        expect(count($row))->toBe(count($headings));
        $rows[] = array_combine($headings, $row);
    }
    fclose($stream);

    return $rows;
}

test('stock exports require authentication', function (string $route) {
    $this->get(route($route))->assertRedirectToRoute('login');
})->with(['balances.export', 'movements.export']);

test('both read roles can download an empty report with headings only', function (bool $administrator) {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 02:03:04', 'UTC'));
    $this->actingAs(User::factory()->create(['is_admin' => $administrator]));
    foreach (['balances.export' => 'current-stock', 'movements.export' => 'stock-history'] as $route => $name) {
        $response = $this->get(route($route))->assertDownload($name.'-20261216-100304.csv');
        expect(inventoryCsvRows($response))->toBe([]);
        expect($response->streamedContent())->toContain('Item code');
    }
    $this->assertDatabaseCount('stock_movements', 0);
    $this->assertDatabaseCount('record_operations', 0);
})->with([false, true]);

test('current stock export keeps exact quantities identifiers special text and count time', function () {
    $actor = User::factory()->administrator()->create();
    $item = Item::factory()->create(['tracking_type' => 'stock', 'code' => '000123', 'name' => "Fictional, \"paper\"\r\n用品", 'unit_of_measure' => 'ream']);
    $location = Location::factory()->create(['code' => '000045']);
    $stock = app(StockManager::class);
    $stock->receive($item, $location, '10.5000', $actor);
    $this->travelTo(CarbonImmutable::parse('2026-12-16 02:03:04', 'UTC'));
    $stock->count($item, $location, '8.2501', '10.5', '10', 'Fictional count', $actor, (string) Str::uuid());
    $this->actingAs($actor);

    $row = inventoryCsvRows($this->get(route('balances.export')))[0];
    expect($row['Item code'])->toBe('000123');
    expect($row['Item name'])->toBe($item->name);
    expect($row['Location code'])->toBe('000045');
    expect($row['Unit of measure'])->toBe('ream');
    expect($row['Recorded quantity'])->toBe('8.2501');
    expect($row['Minimum quantity'])->toBe('10.0000');
    expect($row['Quantity to minimum'])->toBe('1.7499');
    expect($row['Last physical count (MYT)'])->toBe('2026-12-16 10:03:04');
    expect($item->stockBalances()->sole()->quantity)->toBe('8.2501');
});

test('balance filters match the listing including operational archived and never counted positions', function (array $filters, array $expected) {
    $actor = User::factory()->administrator()->create();
    $location = Location::factory()->create();
    $category = ItemCategory::factory()->create();
    foreach (['LOW' => ['2.1234', '5'], 'ZERO' => ['0', null], 'HEALTHY' => ['8', '3'], 'ARCHIVED' => ['1', '5'], 'INACTIVE' => ['1', '5']] as $code => [$quantity, $minimum]) {
        $item = Item::factory()->for($category, 'category')->create(['tracking_type' => 'stock', 'code' => $code, 'name' => 'Fictional '.$code]);
        StockBalance::factory()->create(['item_id' => $item->id, 'location_id' => $location->id, 'quantity' => $quantity, 'minimum_quantity' => $minimum]);
        if ($code === 'ARCHIVED') {
            $item->delete();
        }
        if ($code === 'INACTIVE') {
            $item->update(['is_active' => false]);
        }
        if ($code === 'HEALTHY') {
            app(StockManager::class)->count($item, $location, '8', '8', '3', 'Fictional check', $actor, (string) Str::uuid());
        }
    }
    $this->actingAs($actor);
    $rows = inventoryCsvRows($this->get(route('balances.export', $filters)));
    expect(array_column($rows, 'Item code'))->toBe($expected);
    $this->get(route('balances.index', $filters))->assertOk()->assertViewHas('balances', fn ($balances) => $balances->pluck('item.code')->all() === $expected);
})->with([
    'zero' => [['balance' => 'zero'], ['ZERO']],
    'shortages' => [['balance' => 'low'], ['LOW']],
    'operational' => [['operational' => '1'], ['LOW', 'ZERO', 'HEALTHY']],
    'uncounted search' => [['count_status' => 'never', 'q' => 'HEALTHY'], []],
    'archived retained stock' => [['q' => 'ARCHIVED'], ['ARCHIVED']],
]);

test('exports include every match across pagination and database chunks without writing inventory', function () {
    $category = ItemCategory::factory()->create();
    $location = Location::factory()->create();
    $other = Location::factory()->create();
    $items = Item::factory()->count(525)->for($category, 'category')->create(['tracking_type' => 'stock', 'name' => 'Fictional report match']);
    foreach ($items as $item) {
        StockBalance::factory()->create(['item_id' => $item->id, 'location_id' => $location->id, 'quantity' => '3.1234']);
    }
    StockBalance::factory()->create(['item_id' => $items->first()->id, 'location_id' => $other->id]);
    StockMovement::factory()->count(525)->create(['item_id' => $items->first()->id, 'location_id' => $location->id, 'reference' => 'Fictional report match']);
    StockMovement::factory()->create(['item_id' => $items->first()->id, 'location_id' => $other->id]);
    $this->actingAs(User::factory()->create());
    $writes = [];
    DB::listen(function (QueryExecuted $query) use (&$writes): void {
        if (preg_match('/\A(?:insert|update|delete|replace)/i', $query->sql)) {
            $writes[] = $query->sql;
        }
    });
    foreach (['balances.export', 'movements.export'] as $route) {
        $rows = inventoryCsvRows($this->get(route($route, ['q' => 'Fictional report match', 'location' => $location->id, 'page' => 2])));
        expect($rows)->toHaveCount(525);
        expect(array_unique(array_column($rows, $route === 'balances.export' ? 'Item code' : 'Movement ID')))->toHaveCount(525);
    }
    expect($writes)->toBe([]);
    $this->assertDatabaseCount('stock_balances', 526);
    $this->assertDatabaseCount('stock_movements', 526);
    $this->assertDatabaseCount('record_operations', 0);
});

test('history filters retain exact audit values and use Malaysian date boundaries', function () {
    $actor = User::factory()->create(['name' => 'Fictional actor']);
    $item = Item::factory()->create(['tracking_type' => 'stock']);
    $location = Location::factory()->create();
    $data = ['item_id' => $item->id, 'location_id' => $location->id, 'user_id' => $actor->id, 'type' => 'issue', 'quantity_before' => '10.5000', 'quantity_change' => '-2.1234', 'quantity_after' => '8.3766', 'reference' => 'FIC-REQ', 'reason' => "Fictional notes, \"quoted\"\nSecond line"];
    $start = StockMovement::factory()->create([...$data, 'occurred_at' => '2026-12-15 16:00:00']);
    $end = StockMovement::factory()->create([...$data, 'occurred_at' => '2026-12-16 15:59:59']);
    StockMovement::factory()->create([...$data, 'occurred_at' => '2026-12-16 16:00:00']);
    StockMovement::factory()->create([...$data, 'reference' => 'OTHER', 'occurred_at' => '2026-12-16 10:00:00']);
    $this->actingAs($actor);
    $filters = ['q' => 'FIC-REQ', 'type' => 'issue', 'item' => $item->id, 'location' => $location->id, 'from' => '2026-12-16', 'to' => '2026-12-16'];
    $rows = inventoryCsvRows($this->get(route('movements.export', $filters)));
    expect(array_column($rows, 'Movement ID'))->toBe(['#000002', '#000001']);
    expect($rows[0]['Date and time (MYT)'])->toBe('2026-12-16 23:59:59');
    expect($rows[0]['Quantity change'])->toBe('-2.1234');
    expect($rows[0]['Quantity before'])->toBe('10.5000');
    expect($rows[0]['Quantity after'])->toBe('8.3766');
    expect($rows[0]['Reason'])->toBe($data['reason']);
    expect($rows[0]['Handled by'])->toBe('Fictional actor');
    $this->get(route('movements.index', $filters))->assertViewHas('movements', fn ($movements) => $movements->modelKeys() === [$end->id, $start->id]);
});

test('transfer exports distinguish both legs and ordinary receipts', function () {
    $actor = User::factory()->administrator()->create();
    $item = Item::factory()->create(['tracking_type' => 'stock']);
    $from = Location::factory()->create();
    $to = Location::factory()->create();
    $manager = app(StockManager::class);
    $manager->receive($item, $from, '10.5000', $actor);
    $manager->transfer($item, $from, $to, '2.1234', 'Fictional replenishment', 'FIC-TRANSFER', $actor, (string) Str::uuid());
    $from->delete();
    $item->delete();
    $this->actingAs($actor);
    $rows = inventoryCsvRows($this->get(route('movements.export', ['type' => 'transfer'])));
    expect(array_column($rows, 'Transaction'))->toBe(['Transfer in', 'Transfer out']);
    expect($rows[0]['From location code'])->toBe($from->code);
    expect($rows[0]['To location code'])->toBe($to->code);
    expect($rows[0]['Transfer ID'])->not->toBe('');
    expect($rows[0]['Item status'])->toBe('Archived');
    expect($rows[1]['Location status'])->toBe('Archived');
    expect(inventoryCsvRows($this->get(route('movements.export', ['type' => 'receipt']))))->toHaveCount(1);
});

test('deleted references remain in history but are excluded from current stock exports', function () {
    $actor = User::factory()->administrator()->create();
    $item = Item::factory()->create(['tracking_type' => 'stock']);
    $location = Location::factory()->create();
    app(StockManager::class)->receive($item, $location, '2.1234', $actor);
    foreach ([$item, $location] as $record) {
        $record->removed_at = now();
        $record->save();
        $record->delete();
    }
    $this->actingAs($actor);
    $filters = ['item' => $item->id, 'location' => $location->id];
    $rows = inventoryCsvRows($this->get(route('movements.export', $filters)));
    expect($rows)->toHaveCount(1);
    expect($rows[0]['Item status'])->toBe('Deleted');
    expect($rows[0]['Location status'])->toBe('Deleted');
    expect($rows[0]['Quantity after'])->toBe('2.1234');
    expect(inventoryCsvRows($this->get(route('balances.export', $filters))))->toBe([]);
    $this->assertDatabaseCount('stock_movements', 1);
});

test('current stock export distinguishes absent minimums from configured zero thresholds', function () {
    $this->actingAs(User::factory()->create());
    $item = Item::factory()->create(['tracking_type' => 'stock']);
    $position = StockBalance::factory()->create(['item_id' => $item->id, 'quantity' => '0', 'minimum_quantity' => null]);
    StockBalance::factory()->create(['quantity' => '4', 'minimum_quantity' => '10']);
    $filters = ['item' => $item->id, 'location' => $position->location_id];
    $rows = inventoryCsvRows($this->get(route('balances.export', $filters)));
    expect($rows)->toHaveCount(1);
    expect($rows[0]['Recorded quantity'])->toBe('0.0000');
    expect($rows[0]['Minimum quantity'])->toBe('');
    expect($rows[0]['Quantity to minimum'])->toBe('');
    expect($rows[0]['Last physical count (MYT)'])->toBe('');
    $position->minimum_quantity = '0';
    $position->save();
    $rows = inventoryCsvRows($this->get(route('balances.export', $filters)));
    expect($rows[0]['Minimum quantity'])->toBe('0.0000');
    expect($rows[0]['Quantity to minimum'])->toBe('0');
});

test('spreadsheet formula guards affect exported text only and preserve numeric deductions', function (string $text) {
    $actor = User::factory()->create(['name' => $text]);
    $item = Item::factory()->create(['tracking_type' => 'stock', 'code' => $text, 'name' => $text, 'unit_of_measure' => $text]);
    $location = Location::factory()->create(['code' => $text, 'name' => $text]);
    $movement = StockMovement::factory()->create(['item_id' => $item->id, 'location_id' => $location->id, 'user_id' => $actor->id, 'type' => 'issue', 'quantity_change' => '-1.0000', 'reference' => $text, 'reason' => $text]);
    StockBalance::factory()->create(['item_id' => $item->id, 'location_id' => $location->id, 'quantity' => '2.1234']);
    $this->actingAs($actor);
    $history = inventoryCsvRows($this->get(route('movements.export')))[0];
    foreach (['Item code', 'Item name', 'Unit of measure', 'Location code', 'Location name', 'Reference', 'Reason', 'Handled by'] as $field) {
        expect($history[$field])->toBe("\t".$text);
    }
    expect($history['Quantity change'])->toBe('-1.0000');
    $balance = inventoryCsvRows($this->get(route('balances.export')))[0];
    expect($balance['Item code'])->toBe("\t".$text);
    expect($balance['Recorded quantity'])->toBe('2.1234');
    expect($item->fresh()->name)->toBe($text);
    expect($movement->fresh()->reason)->toBe($text);
})->with(['=1+2', '+1+2', '-1+2', '@SUM(1,2)', "\t=1", "\r=1", "\n=1", '  =1', '＝1+2', '＋1+2', '－1+2', '＠SUM(1,2)']);

test('export links keep applied filters and omit pagination and unrelated parameters', function (string $page, string $export) {
    $this->actingAs(User::factory()->create());
    $response = $this->get(route($page, ['q' => 'Fictional', 'page' => 2, 'unrelated' => 'ignored']))->assertOk();
    $response->assertSee(route($export, ['q' => 'Fictional']))->assertSee('Excel (.xlsx)')->assertSee('CSV (.csv)')->assertSee(route($export, ['q' => 'Fictional', 'format' => 'xlsx']));
    $response->assertDontSee(route($export, ['q' => 'Fictional', 'page' => 2]));
})->with([['balances.index', 'balances.export'], ['movements.index', 'movements.export']]);

test('export filter validation rejects malformed inputs', function (string $route, array $filters, string $field) {
    $this->actingAs(User::factory()->create())->getJson(route($route, $filters))->assertUnprocessable()->assertJsonValidationErrors($field);
    $this->assertDatabaseCount('record_operations', 0);
})->with([
    ['balances.export', ['q' => ['invalid']], 'q'],
    ['balances.export', ['location' => ['invalid']], 'location'],
    ['movements.export', ['from' => '2026-02-30'], 'from'],
    ['movements.export', ['type' => 'unknown'], 'type'],
]);
