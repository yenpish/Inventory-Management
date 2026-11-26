<?php

use App\Models\Item;
use App\Models\Location;
use App\Models\User;
use App\StockManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())->toBe(':memory:');
    $this->artisan('migrate', ['--database' => 'sqlite', '--no-interaction' => true])->assertSuccessful();
    $this->actingAs(User::factory()->administrator()->create());
});
test('stock home has exactly one entry per operation and a distinct count history section', function () {
    $item = Item::factory()->create(['tracking_type' => 'stock']);
    app(StockManager::class)->receive($item, Location::factory()->create(), '5');
    $page = $this->get(route('balances.index'))->assertOk()->assertSee('Not counted yet');
    $document = new DOMDocument;
    @$document->loadHTML($page->getContent());
    $xpath = new DOMXPath($document);
    expect($xpath->query('//a[@href="'.route('counts.create').'"]')->length)->toBe(1);
    expect($xpath->query('//a[@href="'.route('counts.index').'"]')->length)->toBe(1);
    $page->assertSee('New stock count')->assertSee('Count history')->assertDontSee('>Stock counts<', false);
    $this->get(route('counts.index'))->assertOk()->assertSee('No stock counts recorded')->assertSee('Confirmed observations and corrections');
});
test('count history is searchable evidence after confirmation rather than another entry form', function () {
    $item = Item::factory()->create(['tracking_type' => 'stock']);
    $location = Location::factory()->create();
    app(StockManager::class)->count($item, $location, '2.25', '0', '3', 'Fictional cupboard observation', auth()->user(), (string) Str::uuid());
    $this->get(route('counts.index', ['q' => 'cupboard']))->assertOk()->assertSee('2.25')->assertSee('Fictional cupboard observation')->assertSee($item->name);
    $this->get(route('counts.index', ['q' => 'missing']))->assertOk()->assertSee('No results found')->assertDontSee('Fictional cupboard observation');
});
