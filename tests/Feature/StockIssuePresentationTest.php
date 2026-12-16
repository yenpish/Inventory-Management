<?php

use App\Models\Item;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())->toBe(':memory:');
    $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
    $this->actor = User::factory()->administrator()->create(['name' => 'Fictional Aaron']);
    $this->location = Location::factory()->create(['name' => 'Fictional office', 'code' => 'DEMO-OFFICE']);
    $this->paper = Item::factory()->create(['name' => 'Fictional paper', 'code' => 'DEMO-PAPER', 'tracking_type' => 'stock', 'unit_of_measure' => 'box']);
    $this->toner = Item::factory()->create(['name' => 'Fictional toner', 'code' => 'DEMO-TONER', 'tracking_type' => 'stock', 'unit_of_measure' => 'cartridge']);
    foreach ([$this->paper, $this->toner] as $item) {
        StockBalance::factory()->create(['item_id' => $item->id, 'location_id' => $this->location->id, 'quantity' => '5']);
    }
    $this->actingAs($this->actor);
});

test('stock selection exposes one search with visible results instead of a separate dropdown and add button', function () {
    $page = $this->get(route('issue-batches.create', ['location' => $this->location->id]))->assertOk();
    $document = new DOMDocument;
    @$document->loadHTML($page->getContent());
    $xpath = new DOMXPath($document);
    expect($xpath->query('//input[@data-issue-search and @aria-controls="issue-results"]')->length)->toBe(1);
    expect($xpath->query('//ul[@data-issue-results and @aria-label="Available stock items"]')->length)->toBe(1);
    expect($xpath->query('//select[@data-issue-picker] | //button[@data-issue-add]')->length)->toBe(0);
    $page->assertSee('DEMO-PAPER')->assertSee('DEMO-TONER')->assertDontSee('Remaining:');
    $this->assertDatabaseCount('stock_movements', 0);
});

test('review identifies notes quantities and stock after issue with accurate item counts', function (int $count) {
    $data = ['submission_key' => (string) Str::uuid(), 'location_id' => $this->location->id, 'reference' => 'DEMO-REQ-001', 'reason' => 'Fictional office supplies', 'rows' => [['item_id' => $this->paper->id, 'quantity' => '2.1234']]];
    if ($count === 2) {
        $data['rows'][] = ['item_id' => $this->toner->id, 'quantity' => '1'];
    }
    $page = $this->post(route('issue-batches.preview'), $data)->assertOk()->assertSee('Notes')->assertSee('Fictional office supplies')->assertSee('Stock after issue')->assertSee('2.8766')->assertSee('Confirm issue ('.$count.' '.($count === 1 ? 'item' : 'items').')')->assertDontSee('Remaining');
    $edit = $this->post(route('issue-batches.edit'), ['token' => $page->viewData('token')])->assertOk()->assertSee('Quantity to issue')->assertSee('value="2.1234"', false);
    $document = new DOMDocument;
    @$document->loadHTML($edit->getContent());
    $xpath = new DOMXPath($document);
    expect($xpath->query('//*[@data-issue-rows]/*[@data-issue-row]')->length)->toBe($count);
    expect($xpath->query('//*[@data-issue-rows]//output[@data-issue-remaining and @hidden]')->length)->toBe($count);
    $this->assertDatabaseCount('stock_movements', 0);
    $this->assertDatabaseCount('record_operations', 0);
})->with([1, 2]);

test('a one row batch has an accurate history source and keeps its original audit values', function () {
    $key = (string) Str::uuid();
    $page = $this->post(route('issue-batches.preview'), ['submission_key' => $key, 'location_id' => $this->location->id, 'reference' => 'DEMO-REQ-002', 'reason' => 'Fictional single item request', 'rows' => [['item_id' => $this->paper->id, 'quantity' => '1']]])->assertOk();
    $this->post(route('issue-batches.store'), ['token' => $page->viewData('token')])->assertSessionHasNoErrors();
    $movement = StockMovement::sole();
    expect($movement->quantity_before)->toBe('5.0000');
    expect($movement->quantity_after)->toBe('4.0000');
    expect($movement->reason)->toBe('Multiple-item issue '.$key."\nFictional single item request");
    $this->get(route('issue-batches.show', $key))->assertOk()->assertSee('1 item issued')->assertSee('Handled by Fictional Aaron')->assertSee('Batch issue')->assertDontSee('Issued together')->assertSee('Fictional single item request');
    $this->get(route('movements.index', ['q' => $key]))->assertOk()->assertSee('Batch issue')->assertViewHas('movements', fn ($rows) => $rows->total() === 1);
});

test('presentation changes preserve and escape entered names references and notes', function () {
    $name = 'Fictional <script>example</script> — Paper · A4';
    $notes = 'User note — keep this · unchanged';
    $reference = 'DEMO—REF';
    $this->paper->update(['name' => $name]);
    $form = $this->get(route('issue-batches.create', ['location' => $this->location->id]))->assertOk();
    $form->assertDontSee('<script>example</script>', false)->assertSee('&lt;script&gt;example&lt;\/script&gt;', false);
    $key = (string) Str::uuid();
    $preview = $this->post(route('issue-batches.preview'), ['submission_key' => $key, 'location_id' => $this->location->id, 'reason' => $notes, 'reference' => $reference, 'rows' => [['item_id' => $this->paper->id, 'quantity' => '1']]])->assertOk()->assertSee($notes);
    $this->post(route('issue-batches.store'), ['token' => $preview->viewData('token')])->assertSessionHasNoErrors();
    expect($this->paper->fresh()->name)->toBe($name);
    expect(StockMovement::sole()->reference)->toBe($reference);
    expect(StockMovement::sole()->reason)->toBe('Multiple-item issue '.$key."\n".$notes);
});

test('a large eligible catalogue supports reviewing one hundred selected items without writes', function () {
    $items = Item::factory()->count(120)->create(['tracking_type' => 'stock', 'unit_of_measure' => 'metre']);
    foreach ($items as $item) {
        StockBalance::factory()->create(['item_id' => $item->id, 'location_id' => $this->location->id, 'quantity' => '125.1234']);
    }
    $this->get(route('issue-batches.create', ['location' => $this->location->id]))->assertOk()
        ->assertViewHas('balances', fn ($balances) => $balances->count() === 122)
        ->assertSee($items->last()->code);
    $rows = $items->take(100)->map(fn (Item $item): array => ['item_id' => $item->id, 'quantity' => '0.1234'])->all();

    $preview = $this->post(route('issue-batches.preview'), ['submission_key' => (string) Str::uuid(), 'location_id' => $this->location->id, 'rows' => $rows])
        ->assertOk()->assertSee('Confirm issue (100 items)')->assertSee('125');
    $this->post(route('issue-batches.edit'), ['token' => $preview->viewData('token')])->assertOk()
        ->assertViewHas('draft', fn ($draft) => count($draft['rows']) === 100 && $draft['rows'][99]['quantity'] === '0.1234');
    $this->assertDatabaseCount('stock_movements', 0);
    $this->assertDatabaseCount('record_operations', 0);
    expect($items->last()->stockBalances()->sole()->quantity)->toBe('125.1234');
});
