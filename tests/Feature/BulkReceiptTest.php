<?php

use App\Models\Item;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\User;
use App\RecordBatchManager;
use App\StockManager;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())->toBe(':memory:');
    $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
    $this->actor = User::factory()->administrator()->create();
    $this->paper = Item::factory()->create(['code' => 'DEMO-PAPER', 'name' => 'Fictional paper', 'tracking_type' => 'stock', 'unit_of_measure' => 'ream']);
    $this->toner = Item::factory()->create(['code' => 'DEMO-TONER', 'name' => 'Fictional toner', 'tracking_type' => 'stock', 'unit_of_measure' => 'cartridge']);
    $this->pens = Item::factory()->create(['code' => 'DEMO-PENS', 'name' => 'Fictional pens', 'tracking_type' => 'stock', 'unit_of_measure' => 'box']);
    $this->office = Location::factory()->create(['code' => 'DEMO-OFFICE', 'name' => 'Fictional office']);
    $this->store = Location::factory()->create(['code' => 'DEMO-STORE', 'name' => 'Fictional store']);
    $this->balance = StockBalance::factory()->create(['item_id' => $this->paper->id, 'location_id' => $this->office->id, 'quantity' => '7', 'minimum_quantity' => '10']);
    $this->csv = file_get_contents(resource_path('samples/stock-receipts.csv'));
    $this->actingAs($this->actor);
});

function receiptCsv(string $contents, string $name = 'receipts.csv'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, $contents);
}

test('bulk upload review confirm sample and summaries require administrator access', function () {
    $this->get(route('bulk-receipts.create'))->assertOk()->assertSee('Review CSV')->assertSee('Download example CSV')->assertSee('Replace example codes with your saved item and location codes.')->assertSee(route('bulk-receipts.sample'), false)->assertSee('name="_token"', false);
    $this->get(route('bulk-receipts.sample'))->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8')->assertContent($this->csv);
    auth()->logout();
    $this->get(route('bulk-receipts.create'))->assertRedirectToRoute('login');
    $this->post(route('bulk-receipts.preview'), ['submission_key' => (string) Str::uuid(), 'csv' => receiptCsv($this->csv)])->assertRedirectToRoute('login');
    $this->post(route('bulk-receipts.store'))->assertRedirectToRoute('login');
    $this->actingAs(User::factory()->create());
    $this->get(route('bulk-receipts.create'))->assertForbidden();
    $this->get(route('bulk-receipts.sample'))->assertForbidden();
    $this->post(route('bulk-receipts.preview'), ['submission_key' => (string) Str::uuid(), 'csv' => receiptCsv($this->csv)])->assertForbidden();
    $this->post(route('bulk-receipts.store'))->assertForbidden();
    $this->get(route('bulk-receipts.show', (string) Str::uuid()))->assertForbidden();
    $this->get(route('balances.index'))->assertOk()->assertDontSee('Bulk receive');
    $this->assertDatabaseCount('stock_movements', 0);
});

test('preview refresh and cancellation perform no inventory writes', function () {
    $writes = [];
    DB::listen(function (QueryExecuted $query) use (&$writes): void {
        if (preg_match('/\A(?:insert|update|delete)/i', $query->sql)) {
            $writes[] = $query->sql;
        }
    });
    foreach (range(1, 2) as $attempt) {
        $this->get(route('bulk-receipts.create'))->assertOk();
        $page = $this->post(route('bulk-receipts.preview'), ['submission_key' => (string) Str::uuid(), 'csv' => receiptCsv($this->csv)])->assertOk()->assertSee('Confirm 5 receipts')->assertSee('7 → 17')->assertSee('Ready to receive')->assertSee('Rows with errors')->assertDontSee('Unique positions')->assertDontSee('@endif');
        $review = $page->viewData('review');
        expect($review['validCount'])->toBe(5)->and($review['errorCount'])->toBe(0)->and($review['positionCount'])->toBe(5)->and($review['token'])->toBeString();
        $this->get(route('balances.index'))->assertOk();
    }
    expect($writes)->toBe([]);
    expect($this->balance->fresh()->quantity)->toBe('7.0000');
    $this->assertDatabaseCount('stock_balances', 1);
    $this->assertDatabaseCount('stock_movements', 0);
    $this->assertDatabaseCount('record_operations', 0);
});

test('five row batch records exact separate balances receipts actor date reference and summary', function () {
    $this->travelTo(now()->startOfSecond());
    $review = $this->post(route('bulk-receipts.preview'), ['submission_key' => (string) Str::uuid(), 'csv' => receiptCsv($this->csv)])->viewData('review');
    $scope = app(RecordBatchManager::class)->open($this->actor, $review['token']);
    $summary = route('bulk-receipts.show', $scope['batch']);
    $this->post(route('bulk-receipts.store'), ['token' => $review['token']])->assertSessionHasNoErrors()->assertRedirect($summary);
    foreach ([[$this->paper, $this->office, '17.0000'], [$this->paper, $this->store, '5.5000'], [$this->toner, $this->office, '2.0000'], [$this->toner, $this->store, '1.0000'], [$this->pens, $this->office, '12.0000']] as [$item, $location, $quantity]) {
        expect(StockBalance::where('item_id', $item->id)->where('location_id', $location->id)->sole()->quantity)->toBe($quantity);
    }
    foreach (StockMovement::all() as $receipt) {
        expect($receipt->type)->toBe('receipt')->and($receipt->user_id)->toBe($this->actor->id)->and($receipt->reference)->toBe('DEMO-DEL-001')->and($receipt->reason)->toBe('Bulk CSV receipt '.$scope['batch'])->and($receipt->occurred_at->equalTo(now()))->toBeTrue();
    }
    expect($this->balance->fresh()->minimum_quantity)->toBe('10.0000');
    $this->assertDatabaseCount('stock_movements', 5);
    $this->assertDatabaseCount('record_operations', 1);
    $this->assertDatabaseCount('stock_counts', 0);
    $this->assertDatabaseCount('stocktakes', 0);
    $this->get($summary)->assertOk()->assertSee('5 receipts')->assertSee('5 receipts recorded')->assertSee('7 → 17')->assertSee(route('movements.index', ['q' => $scope['batch']]), false);
    $this->get(route('movements.index', ['q' => $scope['batch']]))->assertOk()->assertViewHas('movements', fn ($rows) => $rows->total() === 5);
});

test('repeated confirmation stays a no op after later manual stock operations', function () {
    $review = $this->post(route('bulk-receipts.preview'), ['submission_key' => (string) Str::uuid(), 'csv' => receiptCsv($this->csv)])->viewData('review');
    $data = ['token' => $review['token']];
    $this->post(route('bulk-receipts.store'), $data)->assertSessionHasNoErrors();
    app(StockManager::class)->issue($this->paper, $this->office, '1.2500', $this->actor);
    $this->post(route('bulk-receipts.store'), $data)->assertSessionHasNoErrors()->assertSessionHas('status', 'Already received. No stock changed.');
    expect($this->balance->fresh()->quantity)->toBe('15.7500');
    $this->assertDatabaseCount('stock_movements', 6);
    $this->assertDatabaseCount('record_operations', 1);
    $this->post(route('stock.store', 'receive'), ['item_id' => $this->paper->id, 'location_id' => $this->office->id, 'quantity' => '0.2500', 'submission_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
    expect($this->balance->fresh()->quantity)->toBe('16.0000');
});

test('one invalid receipt blocks the whole preview with a row level error', function (string $quantity) {
    $csv = str_replace('DEMO-PENS,DEMO-OFFICE,12,', 'DEMO-PENS,DEMO-OFFICE,'.$quantity.',', $this->csv);
    $page = $this->post(route('bulk-receipts.preview'), ['submission_key' => (string) Str::uuid(), 'csv' => receiptCsv($csv)])->assertOk()->assertDontSee('Confirm 5 receipts');
    $review = $page->viewData('review');
    expect($review['validCount'])->toBe(4)->and($review['errorCount'])->toBe(1)->and($review['token'])->toBeNull()->and($review['rows'][3]['row'])->toBe(5)->and($review['rows'][3]['errors'])->not->toBeEmpty();
    $this->assertDatabaseCount('stock_movements', 0);
    expect($this->balance->fresh()->quantity)->toBe('7.0000');
})->with(['0', '-1', '1.00001', '1e3', '100000000000000', 'wrong']);

test('duplicates flag every repeated position rather than combining quantities', function () {
    $review = $this->post(route('bulk-receipts.preview'), ['submission_key' => (string) Str::uuid(), 'csv' => receiptCsv($this->csv."DEMO-PAPER,DEMO-OFFICE,2,EXTRA\n")])->assertOk()->assertSee('Duplicate item/location position')->viewData('review');
    expect($review['validCount'])->toBe(4)->and($review['errorCount'])->toBe(2)->and($review['positionCount'])->toBe(5)->and($review['token'])->toBeNull();
    expect($review['rows'][0]['errors'])->not->toBeEmpty()->and($review['rows'][5]['errors'])->not->toBeEmpty();
    $this->assertDatabaseCount('stock_movements', 0);
});

test('missing asset inactive archived and removed codes are rejected', function (string $invalid) {
    if ($invalid === 'missing item') {
        $csv = str_replace('DEMO-PENS', 'MISSING', $this->csv);
    } elseif ($invalid === 'missing location') {
        $csv = str_replace('DEMO-STORE', 'MISSING', $this->csv);
    } else {
        $target = str_contains($invalid, 'location') ? $this->store : $this->pens;
        if (str_contains($invalid, 'inactive')) {
            $target->update(['is_active' => false]);
        } elseif ($invalid === 'asset item') {
            $target->update(['tracking_type' => 'asset']);
        } else {
            $target->delete();
            if ($invalid === 'removed item') {
                $target->removed_at = now();
                $target->save();
            }
        }
        $csv = $this->csv;
    }
    $review = $this->post(route('bulk-receipts.preview'), ['submission_key' => (string) Str::uuid(), 'csv' => receiptCsv($csv)])->assertOk()->viewData('review');
    expect($review['errorCount'])->toBeGreaterThan(0)->and($review['token'])->toBeNull();
    $this->assertDatabaseCount('stock_movements', 0);
    $this->assertDatabaseCount('stock_balances', 1);
})->with(['missing item', 'missing location', 'asset item', 'inactive item', 'inactive location', 'archived item', 'archived location', 'removed item']);

test('invalid CSV syntax headers encoding and control bytes never yield a confirmable review', function (string $csv) {
    $review = $this->post(route('bulk-receipts.preview'), ['submission_key' => (string) Str::uuid(), 'csv' => receiptCsv($csv)])->assertOk()->viewData('review');
    expect($review['token'])->toBeNull();
    expect($review['errorCount'] > 0 || $review['fileErrors'] !== [])->toBeTrue();
    $this->assertDatabaseCount('stock_movements', 0);
})->with([
    '',
    "item_code,location_code,quantity\n",
    "item_code,location_code,quantity\nDEMO-PAPER,DEMO-OFFICE,1,extra\n",
    'item_code,location_code',
    'item_code,location_code,quantity,quantity',
    'item_code,location_code,quantity,unknown',
    "item_code;location_code;quantity\nDEMO-PAPER;DEMO-OFFICE;1",
    "item_code,location_code,quantity\nDEMO-PAPER,DEMO-OFFICE",
    "item_code,location_code,quantity\n\"DEMO-PAPER,DEMO-OFFICE,1",
    "item_code,location_code,quantity\nDEMO-\"PAPER,DEMO-OFFICE,1",
    "item_code,location_code,quantity\n\"DEMO-PAPER\"extra,DEMO-OFFICE,1",
    "\xFF\xFEitem_code,location_code,quantity",
    "item_code,location_code,quantity,reference\nDEMO-PAPER,DEMO-OFFICE,1,caf\xE9",
    "item_code,location_code,quantity,reference\nDEMO-PAPER,DEMO-OFFICE,1,a\0b",
]);

test('UTF8 BOM reordered headers CRLF optional reference and blank lines are supported', function () {
    $csv = "\xEF\xBB\xBFquantity,location_code,item_code\r\n0.1234,DEMO-OFFICE,DEMO-PAPER\r\n\r\n";
    $review = $this->post(route('bulk-receipts.preview'), ['submission_key' => (string) Str::uuid(), 'csv' => receiptCsv($csv)])->assertOk()->viewData('review');
    expect($review['validCount'])->toBe(1)->and($review['errorCount'])->toBe(0);
    $this->post(route('bulk-receipts.store'), ['token' => $review['token']])->assertSessionHasNoErrors();
    expect($this->balance->fresh()->quantity)->toBe('7.1234')->and(StockMovement::sole()->reference)->toBeNull();
});

test('quoted commas quotes newlines and escaped HTML references remain auditable text', function () {
    $reference = "Fictional, \"café\"\n<script>demo()</script>";
    $stream = fopen('php://memory', 'r+');
    fputcsv($stream, ['item_code', 'location_code', 'quantity', 'reference'], escape: '');
    fputcsv($stream, ['DEMO-PAPER', 'DEMO-OFFICE', '1', $reference], escape: '');
    rewind($stream);
    $csv = stream_get_contents($stream);
    fclose($stream);
    $review = $this->post(route('bulk-receipts.preview'), ['submission_key' => (string) Str::uuid(), 'csv' => receiptCsv($csv)])->assertOk()->assertSee('&lt;script&gt;demo()&lt;/script&gt;', false)->assertDontSee('<script>demo()</script>', false)->viewData('review');
    expect($review['errorCount'])->toBe(0);
    $response = $this->post(route('bulk-receipts.store'), ['token' => $review['token']])->assertSessionHasNoErrors();
    expect(StockMovement::sole()->reference)->toBe($reference);
    $this->get($response->headers->get('Location'))->assertOk()->assertSee('&lt;script&gt;demo()&lt;/script&gt;', false)->assertDontSee('<script>demo()</script>', false);
});

test('upload validation limits bytes extension and reference length', function () {
    $this->post(route('bulk-receipts.preview'))->assertSessionHasErrors(['csv' => 'Choose a CSV file.']);
    $this->post(route('bulk-receipts.preview'), ['submission_key' => (string) Str::uuid(), 'csv' => receiptCsv($this->csv, 'receipt.txt')])->assertSessionHasErrors('csv');
    $this->post(route('bulk-receipts.preview'), ['submission_key' => (string) Str::uuid(), 'csv' => receiptCsv(str_repeat('a', 262145))])->assertSessionHasErrors(['csv' => 'The CSV must be 256 KB or smaller.']);
    $csv = "item_code,location_code,quantity,reference\nDEMO-PAPER,DEMO-OFFICE,1,".str_repeat('a', 256);
    $this->post(route('bulk-receipts.preview'), ['submission_key' => (string) Str::uuid(), 'csv' => receiptCsv($csv)])->assertOk()->assertSee('Reference must be 255 characters or fewer.')->assertViewHas('review', fn ($review) => $review['token'] === null);
    $this->assertDatabaseCount('stock_movements', 0);
});

test('one hundred positions are supported but a larger file cannot silently import its first hundred rows', function () {
    $locations = Location::factory()->count(100)->create();
    $csv = "item_code,location_code,quantity\n";
    foreach ($locations as $location) {
        $csv .= 'DEMO-PAPER,'.$location->code.",0.0001\n";
    }
    $overflow = $this->post(route('bulk-receipts.preview'), ['submission_key' => (string) Str::uuid(), 'csv' => receiptCsv($csv."DEMO-PAPER,DEMO-OFFICE,1\n")])->assertOk()->assertSee('Use at most 100 data rows')->viewData('review');
    expect($overflow['validCount'])->toBe(100)->and($overflow['token'])->toBeNull();
    $this->assertDatabaseCount('stock_movements', 0);
    $review = $this->post(route('bulk-receipts.preview'), ['submission_key' => (string) Str::uuid(), 'csv' => receiptCsv($csv)])->assertOk()->viewData('review');
    expect($review['validCount'])->toBe(100);
    $this->post(route('bulk-receipts.store'), ['token' => $review['token']])->assertSessionHasNoErrors();
    $this->assertDatabaseCount('stock_movements', 100);
    expect(StockMovement::first()->quantity_change)->toBe('0.0001');
});

test('stale items locations balances and minimums reject the entire confirmed batch', function (string $change) {
    $review = $this->post(route('bulk-receipts.preview'), ['submission_key' => (string) Str::uuid(), 'csv' => receiptCsv($this->csv)])->viewData('review');
    if ($change === 'item') {
        $this->pens->update(['is_active' => false]);
    } elseif ($change === 'location') {
        $this->store->delete();
    } elseif ($change === 'minimum') {
        app(StockManager::class)->setMinimum($this->paper, $this->office, '15', '10.0000');
    } else {
        app(StockManager::class)->receive($this->paper, $this->office, '1', $this->actor);
    }
    $this->post(route('bulk-receipts.store'), ['token' => $review['token']])->assertStatus(422)->assertSee('No receipts were added')->assertSee('changed. Upload and review the CSV again.')->assertViewHas('review', fn ($review) => $review['errorCount'] > 0 && $review['token'] === null);
    $this->assertDatabaseCount('stock_movements', $change === 'quantity' ? 1 : 0);
    $this->assertDatabaseCount('stock_balances', 1);
    $this->assertDatabaseCount('record_operations', 0);
})->with(['item', 'location', 'minimum', 'quantity']);

test('modified forged expired wrong actor and wrong purpose confirmations cannot receive stock', function () {
    $review = $this->post(route('bulk-receipts.preview'), ['submission_key' => (string) Str::uuid(), 'csv' => receiptCsv($this->csv)])->viewData('review');
    $this->post(route('bulk-receipts.store'), ['token' => $review['token'], 'rows' => [['quantity' => '999']]])->assertSessionHasErrors('rows');
    $this->post(route('bulk-receipts.store'), ['token' => 'changed'.$review['token']])->assertSessionHasErrors('operation');
    $wrong = app(RecordBatchManager::class)->seal($this->actor, ['purpose' => 'stocktake', 'rows' => []]);
    $this->post(route('bulk-receipts.store'), ['token' => $wrong])->assertStatus(422);
    $this->actingAs(User::factory()->administrator()->create());
    $this->post(route('bulk-receipts.store'), ['token' => $review['token']])->assertSessionHasErrors('operation');
    $this->actingAs($this->actor);
    $this->travel(31)->minutes();
    $this->post(route('bulk-receipts.store'), ['token' => $review['token']])->assertSessionHasErrors('operation');
    $this->assertDatabaseCount('stock_movements', 0);
    $this->assertDatabaseCount('record_operations', 0);
});

test('overflow is rejected during preview without relying on floating point arithmetic', function () {
    $this->balance->quantity = '99999999999999.0000';
    $this->balance->save();
    $csv = "item_code,location_code,quantity\nDEMO-PAPER,DEMO-OFFICE,2\n";
    $this->post(route('bulk-receipts.preview'), ['submission_key' => (string) Str::uuid(), 'csv' => receiptCsv($csv)])->assertOk()->assertSee('The resulting balance exceeds the supported quantity range.')->assertViewHas('review', fn ($review) => $review['token'] === null);
    $this->assertDatabaseCount('stock_movements', 0);
});

test('a later receipt or ledger failure rolls back every row and allows a safe retry', function (string $failure) {
    $review = $this->post(route('bulk-receipts.preview'), ['submission_key' => (string) Str::uuid(), 'csv' => receiptCsv($this->csv)])->viewData('review');
    $fail = true;
    if ($failure === 'receipt') {
        StockMovement::creating(function (StockMovement $movement) use (&$fail): void {
            if ($fail && $movement->item_id === $this->toner->id) {
                throw new RuntimeException('Simulated later receipt failure');
            }
        });
    } else {
        DB::listen(function (QueryExecuted $query) use (&$fail): void {
            if ($fail && str_starts_with($query->sql, 'insert') && str_contains($query->sql, 'record_operations')) {
                throw new RuntimeException('Simulated ledger failure');
            }
        });
    }
    try {
        $this->post(route('bulk-receipts.store'), ['token' => $review['token']])->assertStatus(500);
        expect($this->balance->fresh()->quantity)->toBe('7.0000');
        $this->assertDatabaseCount('stock_balances', 1);
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertDatabaseCount('record_operations', 0);
        $fail = false;
        $this->post(route('bulk-receipts.store'), ['token' => $review['token']])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('stock_movements', 5);
    } finally {
        StockMovement::flushEventListeners();
        StockMovement::clearBootedModels();
    }
})->with(['receipt', 'ledger']);

test('preview recovery and summary links are safe and cannot show unrelated manual receipts', function () {
    $this->get(route('bulk-receipts.recover'))->assertRedirectToRoute('bulk-receipts.create');
    app(StockManager::class)->receive($this->paper, $this->office, '1', $this->actor);
    $this->get(route('bulk-receipts.show', (string) Str::uuid()))->assertNotFound();
    $this->get(route('stock.create', ['operation' => 'receive']))->assertOk()->assertSee(route('bulk-receipts.create'), false);
});

test('reposting the same upload after confirmation returns its original batch instead of creating another', function () {
    $key = (string) Str::uuid();
    $review = $this->post(route('bulk-receipts.preview'), ['submission_key' => $key, 'csv' => receiptCsv($this->csv)])->viewData('review');
    $confirmed = $this->post(route('bulk-receipts.store'), ['token' => $review['token']])->assertSessionHasNoErrors();
    $this->post(route('bulk-receipts.preview'), ['submission_key' => $key, 'csv' => receiptCsv($this->csv)])->assertRedirect($confirmed->headers->get('Location'));
    $this->assertDatabaseCount('stock_movements', 5);
});

test('the same upload key cannot confirm or preview different receipt details after it is used', function () {
    $key = (string) Str::uuid();
    $first = $this->post(route('bulk-receipts.preview'), ['submission_key' => $key, 'csv' => receiptCsv($this->csv)])->viewData('review');
    $changed = str_replace('DEMO-PENS,DEMO-OFFICE,12,', 'DEMO-PENS,DEMO-OFFICE,13,', $this->csv);
    $second = $this->post(route('bulk-receipts.preview'), ['submission_key' => $key, 'csv' => receiptCsv($changed)])->viewData('review');
    $this->post(route('bulk-receipts.store'), ['token' => $first['token']])->assertSessionHasNoErrors();
    $this->post(route('bulk-receipts.store'), ['token' => $second['token']])->assertStatus(422)->assertSee('already used with different details');
    $this->post(route('bulk-receipts.preview'), ['submission_key' => $key, 'csv' => receiptCsv($changed)])->assertOk()->assertSee('already received with different details')->assertViewHas('review', fn ($review) => $review['token'] === null);
    $this->assertDatabaseCount('stock_movements', 5);
    expect($this->pens->stockBalances()->sole()->quantity)->toBe('12.0000');
});

test('bulk submission routes enforce CSRF when the unit test bypass is disabled', function () {
    $this->withSession(['_token' => 'fictional-test-csrf']);
    $this->app['env'] = 'local';
    try {
        $this->post(route('bulk-receipts.preview'), ['submission_key' => (string) Str::uuid(), 'csv' => receiptCsv($this->csv)])->assertStatus(419);
        $this->post(route('bulk-receipts.store'), ['token' => 'anything'])->assertStatus(419);
    } finally {
        $this->app['env'] = 'testing';
    }
    $this->assertDatabaseCount('stock_movements', 0);
});

test('current stock keeps single operations in its wrapping toolbar', function () {
    $page = $this->get(route('balances.index'))->assertOk()->assertSeeInOrder([
        route('stock.create', ['operation' => 'receive']),
        route('stock.create', ['operation' => 'issue']), route('transfers.create'),
        route('stocktakes.create'), route('minimums.edit'),
    ]);
    $document = new DOMDocument;
    @$document->loadHTML($page->getContent());
    $xpath = new DOMXPath($document);
    $actions = $xpath->query('//*[@aria-label="Stock actions"]/a');
    expect(array_map(fn (DOMNode $link): string => trim($link->textContent), iterator_to_array($actions)))
        ->toBe(['Receive', 'Issue', 'Transfer', 'Count stock', 'Set minimum']);
    $page->assertDontSee(route('bulk-receipts.create'), false);
});

test('bulk history separates its source and batch while preserving the stored reason', function () {
    $review = $this->post(route('bulk-receipts.preview'), ['submission_key' => (string) Str::uuid(), 'csv' => receiptCsv($this->csv)])->viewData('review');
    $batch = app(RecordBatchManager::class)->open($this->actor, $review['token'])['batch'];
    $this->post(route('bulk-receipts.store'), ['token' => $review['token']])->assertSessionHasNoErrors();
    $page = $this->get(route('movements.index', ['q' => $batch]))->assertOk()->assertSee('Received')->assertSee('DEMO-DEL-001')->assertSee('Bulk receipt')->assertSee('Batch')->assertSee($batch)->assertDontSee('Bulk CSV receipt '.$batch);
    $document = new DOMDocument;
    @$document->loadHTML($page->getContent());
    $xpath = new DOMXPath($document);
    expect($xpath->query('//details//dd[contains(., "'.$batch.'")]')->length)->toBe(5);
    expect(StockMovement::all()->pluck('reason')->unique()->all())->toBe(['Bulk CSV receipt '.$batch]);
});

test('ordinary history reasons are displayed unchanged instead of being mistaken for batch markers', function (string $reason) {
    app(StockManager::class)->receive($this->paper, $this->office, '1', $this->actor, $reason);
    $this->get(route('movements.index'))->assertOk()->assertSee($reason)->assertDontSee('>Bulk receipt<', false);
    expect(StockMovement::sole()->reason)->toBe($reason);
})->with(['Office delivery', 'Bulk CSV receipt not-a-batch', 'Bulk CSV receipt 12345678-1234-1234-1234-123456789012 additional notes']);

test('trimmed quoted codes permit separate locations but duplicate trimmed positions flag both rows', function () {
    $csv = "item_code,location_code,quantity,reference\r\n\" DEMO-PAPER \",\" DEMO-OFFICE \", 0.1234 ,\" REF-ONE \"\r\nDEMO-PAPER,DEMO-STORE,2,REF-TWO\r\n";
    $review = $this->post(route('bulk-receipts.preview'), ['submission_key' => (string) Str::uuid(), 'csv' => receiptCsv($csv)])->assertOk()->viewData('review');
    expect($review['errorCount'])->toBe(0)->and($review['positionCount'])->toBe(2);
    $duplicate = $this->post(route('bulk-receipts.preview'), ['submission_key' => (string) Str::uuid(), 'csv' => receiptCsv($csv."DEMO-PAPER,DEMO-OFFICE,1,REF-THREE\r\n")])->assertOk()->viewData('review');
    expect($duplicate['errorCount'])->toBe(2)->and($duplicate['token'])->toBeNull();
    expect($duplicate['rows'][0]['errors'])->toContain('Duplicate item/location position in this CSV.')
        ->and($duplicate['rows'][2]['errors'])->toContain('Duplicate item/location position in this CSV.');
    $this->assertDatabaseCount('stock_movements', 0);
    $this->post(route('bulk-receipts.store'), ['token' => $review['token']])->assertSessionHasNoErrors();
    expect($this->balance->fresh()->quantity)->toBe('7.1234');
    expect($this->paper->stockBalances()->where('location_id', $this->store->id)->sole()->quantity)->toBe('2.0000');
    expect(StockMovement::orderBy('id')->pluck('reference')->all())->toBe(['REF-ONE', 'REF-TWO']);
});

test('refreshing a completed summary cannot write inventory or duplicate its receipts', function () {
    $review = $this->post(route('bulk-receipts.preview'), ['submission_key' => (string) Str::uuid(), 'csv' => receiptCsv($this->csv)])->viewData('review');
    $response = $this->post(route('bulk-receipts.store'), ['token' => $review['token']])->assertSessionHasNoErrors();
    $writes = [];
    DB::listen(function (QueryExecuted $query) use (&$writes): void {
        if (preg_match('/\A(?:insert|update|delete)/i', $query->sql)) {
            $writes[] = $query->sql;
        }
    });
    $this->get($response->headers->get('Location'))->assertOk()->assertSee('5 receipts');
    $this->get($response->headers->get('Location'))->assertOk()->assertSee('5 receipts');
    expect($writes)->toBe([])->and($this->balance->fresh()->quantity)->toBe('17.0000');
    $this->assertDatabaseCount('stock_movements', 5);
    $this->assertDatabaseCount('record_operations', 1);
});
