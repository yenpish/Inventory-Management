<?php

use App\Models\Equipment;
use App\Models\Item;
use App\Models\Location;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())->toBe(':memory:');
    $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
    $this->actor = User::factory()->administrator()->create();
    $this->asset = Item::factory()->create(['code' => 'DEMO-LAPTOP', 'name' => 'Fictional office laptop', 'tracking_type' => 'asset']);
    $this->parent = Location::factory()->create(['code' => 'DEMO-HQ', 'name' => 'Fictional headquarters']);
    $this->location = Location::factory()->create(['code' => 'DEMO-ROOM', 'name' => 'Fictional meeting room', 'parent_id' => $this->parent->id]);
    $this->equipment = Equipment::factory()->create(['asset_tag' => 'USE-01', 'serial_number' => 'SERIAL-DEMO-01', 'brand' => 'FictionalBrand', 'model' => 'Office 14', 'item_id' => $this->asset->id, 'location_id' => $this->location->id, 'status' => 'available']);
    $this->actingAs($this->actor);
});

test('find requires login and is available to both administrators and viewers', function () {
    auth()->logout();
    $this->get(route('find.index', ['q' => 'USE-01']))->assertRedirectToRoute('login');
    foreach ([$this->actor, User::factory()->create()] as $user) {
        $this->actingAs($user)->get(route('find.index', ['q' => 'USE-01']))->assertOk()->assertSee(route('equipment.show', $this->equipment), false)->assertHeader('Cache-Control', 'no-store, private');
    }
    $this->get(route('dashboard'))->assertOk()->assertSee('aria-label="Quick Find"', false)->assertSee(route('find.index'), false);
});

test('equipment can be found by its identifiers item name brand and model', function (string $term) {
    $this->get(route('find.index', ['q' => $term]))->assertOk()->assertSee('Equipment results')->assertSee('USE-01')->assertSee('SERIAL-DEMO-01')->assertSee('Fictional meeting room')->assertSee('Available')->assertSee(route('equipment.show', $this->equipment), false)->assertDontSee('@endif')->assertDontSee('@else');
})->with(['USE-01', 'SERIAL-DEMO-01', 'office lap', 'FictionalBrand', 'Office 14', 'use-01']);

test('item and sub location searches lead to their existing detail pages', function (string $term, string $kind) {
    $target = $kind === 'items' ? $this->asset : $this->location;
    $page = $this->get(route('find.index', ['q' => $term]))->assertOk()->assertSee(route($kind.'.show', $target), false);
    if ($kind === 'locations') {
        $page->assertSee('Fictional headquarters')->assertSee('DEMO-HQ');
    }
    $this->get(route($kind.'.show', $target))->assertOk();
})->with([['DEMO-LAPTOP', 'items'], ['office lap', 'items'], ['DEMO-ROOM', 'locations'], ['meeting room', 'locations']]);

test('equipment without a manufacturer serial remains identifiable by its internal tag', function () {
    $this->equipment->update(['serial_number' => null]);
    $this->get(route('find.index', ['q' => 'USE-01']))->assertOk()->assertSee('USE-01')->assertSee(route('equipment.show', $this->equipment), false)->assertDontSee('Serial ');
});

test('empty and whitespace searches do not query inventory tables and nonexistent terms have a clear empty state', function () {
    $queries = [];
    DB::listen(function (QueryExecuted $query) use (&$queries): void {
        if (preg_match('/(?:from|join) ["`]?(equipment|items|locations)["`]?\b/i', $query->sql)) {
            $queries[] = $query->sql;
        }
    });
    foreach ([[], ['q' => ''], ['q' => '   ']] as $parameters) {
        $this->get(route('find.index', $parameters))->assertOk()->assertSee('Find equipment, items or locations')->assertViewHas('groups', []);
    }
    expect($queries)->toBe([]);
    $this->get(route('find.index', ['q' => 'NO-SUCH-FICTIONAL-RECORD']))->assertOk()->assertSee('No matching records')->assertDontSee('Equipment results')->assertDontSee('Items results')->assertDontSee('Locations results');
});

test('invalid search input returns a visible concise error on find without running a search', function (mixed $term, string $message) {
    $this->followingRedirects()->from(route('dashboard'))->get(route('find.index', ['q' => $term]))->assertOk()->assertSee($message)->assertDontSee('Equipment results');
})->with([[str_repeat('a', 101), 'Use 100 characters or fewer.'], [['unexpected'], 'Enter a search term.']]);

test('unusual search text is literal safely bound and escaped', function () {
    $item = Item::factory()->create(['code' => 'DEMO-%_!', 'name' => '<script>fictional()</script>', 'tracking_type' => 'stock']);
    $this->get(route('find.index', ['q' => '%_!']))->assertOk()->assertSee('DEMO-%_!')->assertSee('&lt;script&gt;fictional()&lt;/script&gt;', false)->assertDontSee('<script>fictional()</script>', false)->assertViewHas('groups', fn ($groups) => $groups['Items']->modelKeys() === [$item->id] && $groups['Equipment']->isEmpty() && $groups['Locations']->isEmpty());
    $this->get(route('find.index', ['q' => "' OR 1=1 --"]))->assertOk()->assertSee('No matching records')->assertViewHas('groups', fn ($groups) => collect($groups)->every(fn ($rows) => $rows->isEmpty()));
    $this->get(route('find.index', ['q' => '<script>fictional()</script>']))->assertOk()->assertSee('DEMO-%_!')->assertDontSee('<script>fictional()</script>', false);
});

test('archived and inactive records remain findable for existing readers but removed records are excluded', function () {
    $this->equipment->delete();
    $this->asset->delete();
    $this->location->delete();
    $inactive = Item::factory()->create(['code' => 'DEMO-INACTIVE', 'is_active' => false]);
    foreach ([$this->actor, User::factory()->create()] as $user) {
        $this->actingAs($user)->get(route('find.index', ['q' => 'USE-01']))->assertOk()->assertSee('Archived')->assertSee(route('equipment.show', $this->equipment), false);
        $this->get(route('find.index', ['q' => 'DEMO-ROOM']))->assertOk()->assertSee('Archived')->assertSee(route('locations.show', $this->location), false);
        $this->get(route('find.index', ['q' => 'DEMO-LAPTOP']))->assertOk()->assertSee('Archived')->assertSee(route('items.show', $this->asset), false);
        $this->get(route('find.index', ['q' => 'DEMO-INACTIVE']))->assertOk()->assertSee('Inactive')->assertSee(route('items.show', $inactive), false);
    }
    foreach ([$this->equipment, $this->asset, $this->location] as $record) {
        $record->removed_at = now();
        $record->save();
    }
    foreach (['USE-01', 'DEMO-LAPTOP', 'DEMO-ROOM', 'Fictional office laptop'] as $term) {
        $this->get(route('find.index', ['q' => $term]))->assertOk()->assertSee('No matching records');
    }
});

test('removed equipment parents cannot leak into equipment search through an OR match', function (string $parent) {
    $record = $parent === 'item' ? $this->asset : $this->location;
    $record->delete();
    $record->removed_at = now();
    $record->save();
    $this->get(route('find.index', ['q' => 'USE-01']))->assertOk()->assertSee('No matching records')->assertDontSee('USE-01 ·');
})->with(['item', 'location']);

test('find caps each group prioritises exact codes and eager loads result metadata', function () {
    Item::factory()->count(12)->create(['name' => 'Fictional matching item']);
    Location::factory()->count(12)->create(['name' => 'Fictional matching room', 'parent_id' => $this->parent->id]);
    Equipment::factory()->count(12)->sequence(fn ($sequence) => ['asset_tag' => 'A-'.$sequence->index])->create(['item_id' => $this->asset->id, 'location_id' => $this->location->id]);
    $queries = [];
    DB::listen(function (QueryExecuted $query) use (&$queries): void {
        $queries[] = $query->sql;
    });
    $page = $this->get(route('find.index', ['q' => 'Fictional']))->assertOk()->assertSee('First 10 matches');
    expect(count($queries))->toBeLessThanOrEqual(7);
    foreach ($page->viewData('groups') as $records) {
        expect($records)->toHaveCount(11);
    }
    $document = new DOMDocument;
    @$document->loadHTML($page->getContent());
    $xpath = new DOMXPath($document);
    foreach (['Equipment', 'Items', 'Locations'] as $label) {
        expect($xpath->query('//section[@aria-label="'.$label.' results"]//li/a')->length)->toBe(10);
    }
    Item::factory()->count(12)->sequence(fn ($sequence) => ['code' => 'DEMO-LAPTOP-'.$sequence->index])->create();
    $this->get(route('find.index', ['q' => 'DEMO-LAPTOP']))->assertOk()->assertViewHas('groups', fn ($groups) => $groups['Items']->first()->id === $this->asset->id);
});

test('find is read only across searches details and back navigation', function () {
    $writes = [];
    DB::listen(function (QueryExecuted $query) use (&$writes): void {
        if (preg_match('/\A(?:insert|update|delete)/i', $query->sql)) {
            $writes[] = $query->sql;
        }
    });
    $this->get(route('find.index', ['q' => '  USE-01  ']))->assertOk()->assertSee('USE-01');
    $this->get(route('equipment.show', $this->equipment))->assertOk();
    $this->get(route('find.index', ['q' => 'USE-01']))->assertOk();
    expect($writes)->toBe([])->and($this->equipment->fresh()->status)->toBe('available');
    $this->assertDatabaseCount('stock_movements', 0);
    $this->assertDatabaseCount('equipment_events', 0);
    $this->assertDatabaseCount('equipment_assignments', 0);
});
