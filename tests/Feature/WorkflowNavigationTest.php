<?php

use App\Models\Equipment;
use App\Models\Item;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\Stocktake;
use App\Models\User;
use App\StockManager;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
    $this->admin = User::factory()->administrator()->create();
    $this->actingAs($this->admin);
});

function navigationDocument(string $html): DOMXPath
{
    $document = new DOMDocument;
    @$document->loadHTML($html);

    return new DOMXPath($document);
}

test('minimum forms labels and location reports keep their owning sidebar section active', function () {
    $unit = Equipment::factory()->create();
    foreach ([route('minimums.edit') => 'balances.index', route('labels.show', $unit) => 'equipment.index', route('locations.snapshot', $unit->location) => 'locations.index'] as $url => $section) {
        $page = $this->get($url)->assertOk();
        $xpath = navigationDocument($page->getContent());
        expect($xpath->query('//a[@href="'.route($section).'" and @aria-current="page"]')->length)->toBe(2);
    }
});

test('deleted items has one administrator sidebar home outside the account menu', function () {
    $page = $this->get(route('deleted-records.index'))->assertOk();
    $xpath = navigationDocument($page->getContent());
    expect($xpath->query('//a[@href="'.route('deleted-records.index').'" and @aria-current="page"]')->length)->toBe(2);
    expect($xpath->query('//header//a[@href="'.route('deleted-records.index').'"]')->length)->toBe(0);
    expect($xpath->query('//a[@aria-label="Deleted Items"]//svg')->length)->toBe(2);
    $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk()->assertDontSee('aria-label="Deleted Items"', false);
    $this->get(route('deleted-records.index'))->assertForbidden();
});

test('count history has a single parent link and no competing starting actions', function () {
    $page = $this->get(route('counts.index'))->assertOk()->assertSee('Count history')->assertDontSee('Physical count history')->assertDontSee('Individual count history');
    $xpath = navigationDocument($page->getContent());
    expect($xpath->query('//main/a[@href="'.route('stocktakes.index').'"]')->length)->toBe(1);
    expect($xpath->query('//main//a[@href="'.route('counts.create').'"]')->length)->toBe(0);
    expect($xpath->query('//main//a[@href="'.route('stocktakes.create').'"]')->length)->toBe(0);
    $this->get(route('stocktakes.index'))->assertSee('Count stock')->assertSee('Count history');
});

test('contextual counting uses the common worksheet and excludes unavailable items', function () {
    $location = Location::factory()->create();
    $item = Item::factory()->create(['tracking_type' => 'stock']);
    $other = Item::factory()->create(['tracking_type' => 'stock']);
    $archived = Item::factory()->create(['tracking_type' => 'stock']);
    foreach ([$item, $other, $archived] as $record) {
        app(StockManager::class)->receive($record, $location, '5');
    }
    $archived->delete();
    $page = $this->get(route('stocktakes.create', ['item' => $item->id, 'location' => $location->id]))->assertOk()->assertSee($item->code)->assertDontSee($other->code)->assertDontSee($archived->code);
    $page->assertSee('Count an unlisted item')->assertSee('Set minimum')->assertSee(route('minimums.edit', ['location' => $location->id, 'item' => $item->id]));
    $this->get(route('stocktakes.create', ['location' => $location->id]))->assertOk()->assertSee($other->code)->assertDontSee($archived->code);
    $this->get(route('stocktakes.create', ['item' => $archived->id]))->assertNotFound();
    $asset = Item::factory()->create(['tracking_type' => 'asset']);
    $this->get(route('stocktakes.create', ['item' => $asset->id]))->assertNotFound();
    $this->get(route('items.show', $item))->assertSee('href="'.route('stocktakes.create', ['item' => $item->id]).'"', false);
});

test('one item counting follows worksheet review report and count history without changing other stock', function () {
    $location = Location::factory()->create();
    $item = Item::factory()->create(['tracking_type' => 'stock']);
    $other = Item::factory()->create(['tracking_type' => 'stock']);
    app(StockManager::class)->receive($item, $location, '10.5');
    app(StockManager::class)->receive($other, $location, '4');
    $this->get(route('stocktakes.create', ['location' => $location->id]))->assertOk();
    $preview = $this->post(route('stocktakes.preview'), ['location_id' => $location->id, 'counts' => [$item->id => '8.25', $other->id => ''], 'reason' => 'Fictional office check'])->assertOk()->assertSee('Confirm count')->assertSee('-2.25');
    $this->get(route('stocktakes.index'))->assertOk();
    expect($item->stockBalances()->sole()->quantity)->toBe('10.5000');
    $this->post(route('stocktakes.store'), ['token' => $preview->viewData('token')])->assertRedirect(route('stocktakes.show', Stocktake::sole()));
    $this->get(route('stocktakes.show', Stocktake::sole()))->assertOk()->assertSee('Print report')->assertSee('8.25');
    $this->get(route('counts.index'))->assertOk()->assertSee('Fictional office check')->assertSee('href="'.route('items.show', $item).'"', false);
    expect($other->stockBalances()->sole()->quantity)->toBe('4.0000');
    $this->assertDatabaseCount('stocktake_entries', 1);
    $this->assertDatabaseCount('stock_counts', 1);
    $this->assertDatabaseCount('stock_movements', 3);
});

test('record details and edit cancellation return to deterministic parent pages', function () {
    $item = Item::factory()->create();
    $location = Location::factory()->create();
    $unit = Equipment::factory()->create();
    foreach ([['items.show', $item, 'items.index'], ['locations.show', $location, 'locations.index'], ['equipment.show', $unit, 'equipment.index']] as [$route, $record, $parent]) {
        $page = $this->get(route($route, $record))->assertOk();
        $xpath = navigationDocument($page->getContent());
        expect($xpath->query('//main/a[contains(@class,"page-back") and @href="'.route($parent).'"]')->length)->toBe(1);
    }
    $this->get(route('catalog.edit', ['items', $item->id]))->assertSee('href="'.route('items.show', $item).'"', false);
    $this->actingAs(User::factory()->create())->get(route('counts.index'))->assertOk()->assertDontSee('Confirm count');
    $this->get(route('stocktakes.create'))->assertForbidden();
});

test('stock alternatives share placement styling and parent navigation', function (string $operation, string $alternative, string $label) {
    $parent = route('stock.create', ['operation' => $operation]);
    $entry = $this->get($parent)->assertOk();
    $xpath = navigationDocument($entry->getContent());
    $link = $xpath->query('//main//a[@href="'.route($alternative.'.create').'" and contains(@class,"button-secondary")]')->item(0);
    expect($link)->not->toBeNull();
    expect(trim($link->textContent))->toBe($label);
    expect($link->parentNode->getAttribute('class'))->toBe('mb-3 flex justify-end');
    expect($link->parentNode->parentNode->getAttribute('class'))->toBe('mx-auto w-full max-w-3xl');
    $form = $this->get(route($alternative.'.create'))->assertOk();
    $xpath = navigationDocument($form->getContent());
    expect($xpath->query('//main/a[contains(@class,"page-back") and @href="'.$parent.'"]')->length)->toBe(1);
    expect($xpath->query('//main//a[normalize-space(.)="Cancel" and @href="'.$parent.'"]')->length)->toBe(1);
    $this->get($parent)->assertOk();
    $this->assertDatabaseCount('stock_movements', 0);
})->with([
    ['receive', 'bulk-receipts', 'Bulk receive'],
    ['issue', 'issue-batches', 'Issue multiple items'],
]);

test('stock alternative review cancellation returns to its parent without changing inventory', function (string $operation) {
    $item = Item::factory()->create(['tracking_type' => 'stock', 'code' => 'DEMO-STOCK']);
    $location = Location::factory()->create(['code' => 'DEMO-OFFICE']);
    $balance = StockBalance::factory()->create(['item_id' => $item->id, 'location_id' => $location->id, 'quantity' => '10']);
    if ($operation === 'receive') {
        $page = $this->post(route('bulk-receipts.preview'), ['submission_key' => (string) Str::uuid(), 'csv' => UploadedFile::fake()->createWithContent('fictional.csv', "item_code,location_code,quantity\nDEMO-STOCK,DEMO-OFFICE,2\n")])->assertOk();
        $parent = route('stock.create', ['operation' => 'receive']);
        $page->assertSee('Choose another CSV')->assertSee('Review receipts')->assertSee('button-primary');
    } else {
        $page = $this->post(route('issue-batches.preview'), ['submission_key' => (string) Str::uuid(), 'location_id' => $location->id, 'rows' => [['item_id' => $item->id, 'quantity' => '2']]])->assertOk();
        $parent = route('stock.create', ['operation' => 'issue', 'location' => $location->id]);
        $page->assertSee('Edit issue')->assertSee('Review stock issue')->assertSee('button-primary');
        $form = $this->get(route('issue-batches.create', ['location' => $location->id]))->assertOk();
        $formXpath = navigationDocument($form->getContent());
        expect($formXpath->query('//main/a[contains(@class,"page-back") and @href="'.$parent.'"]')->length)->toBe(1);
        expect($formXpath->query('//main//a[normalize-space(.)="Cancel" and @href="'.$parent.'"]')->length)->toBe(1);
    }
    $xpath = navigationDocument($page->getContent());
    expect($xpath->query('//main/a[contains(@class,"page-back")]')->length)->toBe(0);
    expect($xpath->query('//main//a[normalize-space(.)="Cancel" and @href="'.$parent.'"]')->length)->toBe(1);
    $this->get($parent)->assertOk();
    expect($balance->fresh()->quantity)->toBe('10.0000');
    $this->assertDatabaseCount('stock_movements', 0);
    $this->assertDatabaseCount('record_operations', 0);
})->with(['receive', 'issue']);
