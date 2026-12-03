<?php

use App\Http\Requests\StoreEquipmentRequest;
use App\Models\Equipment;
use App\Models\Item;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\User;
use App\StockManager;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    expect(config('database.default'))->toBe('sqlite');
    expect(array_keys(config('database.connections')))->toBe(['sqlite']);
    expect(DB::connection()->getDatabaseName())->toBe(':memory:');
    $this->artisan('migrate', ['--database' => 'sqlite', '--no-interaction' => true])->assertSuccessful();
});

test('equipment browsing requires login and only administrators can register', function () {
    $this->get(route('equipment.index'))->assertRedirectToRoute('login');
    $this->get(route('equipment.create'))->assertRedirectToRoute('login');
    $this->post(route('equipment.store'), [])->assertRedirectToRoute('login');
    $this->actingAs(User::factory()->create());
    $this->get(route('equipment.index'))->assertOk()->assertSee('No equipment registered')->assertDontSee('Register equipment');
    $this->get(route('equipment.create'))->assertForbidden();
    $this->post(route('equipment.store'), [])->assertForbidden();
    $this->actingAs(User::factory()->administrator()->create());
    $this->get(route('equipment.index'))->assertOk()->assertSee('Register equipment');
    $this->get(route('equipment.create'))->assertOk()->assertSee('Add asset item')->assertSee('Add location');
    $this->assertDatabaseCount('equipment', 0);
});

test('administrator registration creates one physical unit and preserves all fields', function (string $status) {
    $this->actingAs(User::factory()->administrator()->create());
    $item = Item::factory()->create(['tracking_type' => 'asset', 'unit_of_measure' => 'piece']);
    $location = Location::factory()->create();
    $data = [
        'item_id' => $item->id, 'asset_tag' => ' fic-eq-001 ', 'serial_number' => 'FIC-SN-001',
        'brand' => 'Fictional Brand', 'model' => 'Model One', 'location_id' => $location->id, 'status' => $status,
        'quantity' => '99', 'user_id' => 999, 'deleted_at' => now()->toDateTimeString(),
    ];
    $this->post(route('equipment.store'), $data)->assertRedirectToRoute('equipment.index', ['q' => 'FIC-EQ-001'])
        ->assertSessionHasNoErrors()->assertSessionHas('status', 'Equipment FIC-EQ-001 registered.');
    $unit = Equipment::sole();
    expect($unit->asset_tag)->toBe('FIC-EQ-001')->and($unit->serial_number)->toBe('FIC-SN-001');
    expect($unit->brand)->toBe('Fictional Brand')->and($unit->model)->toBe('Model One')->and($unit->status)->toBe($status);
    expect($unit->item->is($item))->toBeTrue()->and($unit->location->is($location))->toBeTrue();
    expect($item->equipment->sole()->is($unit))->toBeTrue()->and($location->equipment->sole()->is($unit))->toBeTrue();
    expect($unit->trashed())->toBeFalse();
    $this->get(route('equipment.index'))->assertOk()->assertSee('FIC-EQ-001')->assertSee('FIC-SN-001')->assertSee(Equipment::Statuses[$status]);
    $this->assertDatabaseCount('stock_balances', 0);
    $this->assertDatabaseCount('stock_movements', 0);
})->with(['available', 'maintenance', 'retired']);

test('serial number is optional and does not replace the unique asset tag', function () {
    $this->actingAs(User::factory()->administrator()->create());
    $unit = Equipment::factory()->create(['serial_number' => null]);
    $data = ['item_id' => $unit->item_id, 'asset_tag' => 'FIC-NEW', 'brand' => 'Fictional', 'model' => 'Model One', 'location_id' => $unit->location_id, 'status' => 'available'];
    $this->post(route('equipment.store'), $data)->assertSessionHasNoErrors();
    expect(Equipment::where('asset_tag', 'FIC-NEW')->sole()->serial_number)->toBeNull();
    $this->assertDatabaseCount('equipment', 2);
});

test('duplicate tags and repeated submissions cannot create duplicate equipment', function () {
    $this->actingAs(User::factory()->administrator()->create());
    $unit = Equipment::factory()->create(['asset_tag' => 'FIC-EXISTING']);
    $data = ['item_id' => $unit->item_id, 'asset_tag' => ' fic-existing ', 'brand' => 'Fictional', 'model' => 'Model One', 'location_id' => $unit->location_id, 'status' => 'available'];
    $this->post(route('equipment.store'), $data)->assertSessionHasErrors('asset_tag');
    $unit->delete();
    $this->post(route('equipment.store'), $data)->assertSessionHasErrors('asset_tag');
    $data['asset_tag'] = 'FIC-NEW';
    $this->post(route('equipment.store'), $data)->assertSessionHasNoErrors();
    $this->post(route('equipment.store'), $data)->assertSessionHasErrors('asset_tag');
    $this->assertDatabaseCount('equipment', 2);
});

test('database unique and restrictive foreign keys preserve equipment references', function () {
    $unit = Equipment::factory()->create(['asset_tag' => 'FIC-UNIQUE']);
    try {
        Equipment::factory()->create(['asset_tag' => $unit->asset_tag]);
        $this->fail('Expected the unique asset tag constraint.');
    } catch (QueryException $exception) {
        expect($exception->getMessage())->toContain('UNIQUE');
    }
    foreach ([$unit->item, $unit->location] as $parent) {
        try {
            $parent->forceDelete();
            $this->fail('Expected a restrictive foreign key.');
        } catch (QueryException $exception) {
            expect($exception->getMessage())->toContain('FOREIGN KEY');
        }
    }
    $this->assertDatabaseCount('equipment', 1);
});

test('registration rejects invalid stock inactive archived and missing references', function (string $invalid, string $field) {
    $this->actingAs(User::factory()->administrator()->create());
    $item = Item::factory()->create(['tracking_type' => 'asset']);
    $location = Location::factory()->create();
    match ($invalid) {
        'stock item' => $item->update(['tracking_type' => 'stock']),
        'inactive item' => $item->update(['is_active' => false]),
        'archived item' => $item->delete(),
        'inactive location' => $location->update(['is_active' => false]),
        'archived location' => $location->delete(),
        default => null,
    };
    $data = ['item_id' => $invalid === 'missing item' ? 999999 : $item->id, 'asset_tag' => 'FIC-EQ-01',
        'brand' => 'Fictional', 'model' => 'Model One', 'location_id' => $invalid === 'missing location' ? 999999 : $location->id, 'status' => 'available'];
    $this->post(route('equipment.store'), $data)->assertSessionHasErrors($field);
    $this->assertDatabaseCount('equipment', 0);
})->with([
    ['stock item', 'item_id'], ['inactive item', 'item_id'], ['archived item', 'item_id'],
    ['missing item', 'item_id'], ['inactive location', 'location_id'], ['archived location', 'location_id'], ['missing location', 'location_id'],
]);

test('required metadata status and field lengths are validated', function () {
    $this->actingAs(User::factory()->administrator()->create());
    $this->post(route('equipment.store'), [])->assertSessionHasErrors(['asset_tag', 'item_id', 'brand', 'model', 'location_id', 'status']);
    $unit = Equipment::factory()->create();
    $data = ['item_id' => $unit->item_id, 'asset_tag' => str_repeat('A', 256), 'serial_number' => str_repeat('S', 256),
        'brand' => str_repeat('B', 256), 'model' => str_repeat('M', 256), 'location_id' => $unit->location_id, 'status' => 'assigned'];
    $this->post(route('equipment.store'), $data)->assertSessionHasErrors(['asset_tag', 'serial_number', 'brand', 'model', 'status']);
    $this->assertDatabaseCount('equipment', 1);
});

test('validation errors and old values are visible after redirect', function () {
    $this->actingAs(User::factory()->administrator()->create());
    $this->from(route('equipment.create'))->post(route('equipment.store'), ['asset_tag' => 'fic-draft'])
        ->assertRedirectToRoute('equipment.create')->assertSessionHasErrors('brand');
    $this->withCookie(session()->getName(), session()->getId())->get(route('equipment.create'))
        ->assertOk()->assertSee('Please check the following:')->assertSee('fic-draft')->assertSee('The brand field is required.');
});

test('only eligible asset items and locations are offered for registration', function () {
    $this->actingAs(User::factory()->administrator()->create());
    $asset = Item::factory()->create(['tracking_type' => 'asset', 'name' => 'Fictional eligible laptop']);
    $stock = Item::factory()->create(['name' => 'Fictional stock paper']);
    $inactive = Item::factory()->create(['tracking_type' => 'asset', 'is_active' => false, 'name' => 'Fictional inactive laptop']);
    $archived = Item::factory()->create(['tracking_type' => 'asset', 'name' => 'Fictional archived laptop']);
    $archived->delete();
    $location = Location::factory()->create(['name' => 'Fictional eligible store']);
    Location::factory()->create(['is_active' => false, 'name' => 'Fictional inactive store']);
    $this->get(route('equipment.create'))->assertOk()->assertSee($asset->name)->assertSee($location->name)
        ->assertDontSee($stock->name)->assertDontSee($inactive->name)->assertDontSee($archived->name)->assertDontSee('Fictional inactive store');
});

test('registered and archived equipment prevent item type changes through HTTP and Eloquent', function (bool $archived) {
    $this->actingAs(User::factory()->administrator()->create());
    $unit = Equipment::factory()->create();
    if ($archived) {
        $unit->delete();
    }
    $item = $unit->item;
    $this->get('/items/'.$item->id.'/edit')->assertOk()->assertSee('Item type is fixed once equipment is registered.');
    $data = ['code' => $item->code, 'name' => $item->name, 'item_category_id' => $item->item_category_id, 'tracking_type' => 'stock', 'unit_of_measure' => $item->unit_of_measure, 'is_active' => 1];
    $this->put('/items/'.$item->id, $data)->assertSessionHasErrors('tracking_type');
    expect($item->fresh()->tracking_type)->toBe('asset');
    expect(fn () => $item->update(['tracking_type' => 'stock']))->toThrow(ValidationException::class);
    expect($item->fresh()->tracking_type)->toBe('asset');
    $data['tracking_type'] = 'asset';
    $data['name'] = 'Fictional renamed laptop';
    $this->put('/items/'.$item->id, $data)->assertSessionHasNoErrors();
    expect($item->fresh()->name)->toBe('Fictional renamed laptop');
})->with([true, false]);

test('unused item types can still change and stock item protections remain intact', function () {
    $item = Item::factory()->create(['tracking_type' => 'asset']);
    $item->update(['tracking_type' => 'stock']);
    $location = Location::factory()->create();
    $manager = app(StockManager::class);
    $manager->receive($item, $location, '10.5000');
    $manager->issue($item, $location, '2.2500');
    expect(StockBalance::sole()->quantity)->toBe('8.2500');
    expect(fn () => $manager->issue($item, $location, '9'))->toThrow(ValidationException::class);
    $this->assertDatabaseCount('stock_movements', 2);
    $unit = Equipment::factory()->create();
    expect(fn () => $manager->receive($unit->item, $unit->location, '1'))->toThrow(ValidationException::class);
    expect(fn () => $manager->issue($unit->item, $unit->location, '1'))->toThrow(ValidationException::class);
    expect(StockBalance::sole()->quantity)->toBe('8.2500');
});

test('equipment searches combine status item and location filters with pagination', function () {
    $this->actingAs(User::factory()->create());
    $item = Item::factory()->create(['tracking_type' => 'asset', 'name' => 'Fictional search laptop']);
    $location = Location::factory()->create();
    $matches = Equipment::factory()->for($item)->for($location)->count(23)->sequence(fn ($sequence) => ['asset_tag' => 'FIC-MATCH-'.str_pad((string) $sequence->index, 3, '0', STR_PAD_LEFT)])
        ->create(['brand' => 'Fictional Filter Brand', 'status' => 'maintenance']);
    Equipment::factory()->for($item)->for($location)->create(['brand' => 'Fictional Filter Brand', 'status' => 'available']);
    Equipment::factory()->for($item)->create(['brand' => 'Fictional Filter Brand', 'status' => 'maintenance']);
    $response = $this->get(route('equipment.index', ['q' => 'Fictional Filter', 'item' => $item->id, 'location' => $location->id, 'status' => 'maintenance', 'page' => 2]))->assertOk();
    $paginator = $response->viewData('equipment');
    expect($paginator->total())->toBe(23)->and($paginator->modelKeys())->toBe($matches->slice(20)->values()->modelKeys());
    expect($paginator->url(1))->toContain('q=Fictional%20Filter')->toContain('status=maintenance')->toContain('item='.$item->id)->toContain('location='.$location->id);
    $this->get(route('equipment.index', ['status' => 'retired']))->assertOk()->assertSee('No matching equipment');
});

test('equipment search finds tags serials brands models and related item codes', function (string $search) {
    $this->actingAs(User::factory()->create());
    $item = Item::factory()->create(['tracking_type' => 'asset', 'code' => 'FIC-LAPTOP', 'name' => 'Fictional office laptop']);
    Equipment::factory()->for($item)->create(['asset_tag' => 'FIC-EQ-7788', 'serial_number' => 'FIC-SERIAL-7788', 'brand' => 'FictionalAcme', 'model' => 'FictionalModelZ']);
    Equipment::factory()->create();
    $this->get(route('equipment.index', ['q' => $search]))->assertOk()->assertViewHas('equipment', fn ($rows): bool => $rows->total() === 1);
})->with(['FIC-EQ-7788', 'FIC-SERIAL-7788', 'FictionalAcme', 'FictionalModelZ', 'FIC-LAPTOP', 'Fictional office laptop']);

test('equipment filters reject invalid values and search remains parameter bound', function () {
    $this->actingAs(User::factory()->create());
    Equipment::factory()->create();
    $this->get(route('equipment.index', ['status' => 'unknown', 'item' => 9999, 'location' => 9999, 'page' => 0]))->assertSessionHasErrors(['status', 'item', 'location', 'page']);
    $this->get(route('equipment.index', ['q' => "%' OR 1=1 --"]))->assertOk()->assertViewHas('equipment', fn ($rows): bool => $rows->total() === 0);
});

test('archived parents remain visible and user supplied details are escaped', function () {
    $this->actingAs(User::factory()->create());
    $unit = Equipment::factory()->create(['brand' => '<script>fictional()</script>', 'model' => '<img src=x onerror=fictional()>']);
    $unit->item->delete();
    $unit->location->delete();
    $response = $this->get(route('equipment.index'))->assertOk()->assertSee('Archived item')->assertSee('Archived location');
    $response->assertDontSee('<script>fictional()</script>', false)->assertDontSee('<img src=x onerror=fictional()>', false);
    expect($unit->fresh()->item)->not->toBeNull();
    expect($unit->fresh()->location)->not->toBeNull();
});

test('equipment navigation and rendered pages are clean and maintain section context', function () {
    $this->actingAs(User::factory()->administrator()->create());
    Equipment::factory()->create();
    foreach (['equipment.index', 'equipment.create'] as $route) {
        $response = $this->get(route($route))->assertOk()->assertSee('Equipment');
        expect($response->getContent())->not->toMatch('/@(can|endcan|if|endif|foreach|endforeach|csrf)\\b/');
        $document = new DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new DOMXPath($document);
        $links = $xpath->query('//nav[@aria-label="Main navigation"]/a[@aria-current="page"]');
        expect($links->length)->toBe(2);
        foreach ($links as $link) {
            expect($link->getAttribute('href'))->toBe(route('equipment.index'));
        }
    }
    $this->put('/equipment/1', [])->assertSessionHasErrors(['brand', 'model']);
    $this->delete('/equipment/1')->assertStatus(405);
});

test('equipment registration uses normal CSRF protection', function () {
    $this->app->bind(PreventRequestForgery::class, function (Application $app): PreventRequestForgery {
        return new class($app, $app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        };
    });
    $this->actingAs(User::factory()->administrator()->create());
    $this->post(route('equipment.store'), [])->assertStatus(419);
    $this->assertDatabaseCount('equipment', 0);
});

test('registration rechecks locked records when eligibility changes after validation', function (string $field) {
    $this->actingAs(User::factory()->administrator()->create());
    $item = Item::factory()->create(['tracking_type' => 'asset']);
    $location = Location::factory()->create();
    $this->app->afterResolving(StoreEquipmentRequest::class, function (StoreEquipmentRequest $request) use ($item, $location, $field): void {
        if ($field === 'item_id') {
            Item::whereKey($item->id)->update(['tracking_type' => 'stock']);
        } else {
            Location::whereKey($location->id)->update(['is_active' => false]);
        }
    });
    $this->post(route('equipment.store'), [
        'item_id' => $item->id, 'location_id' => $location->id, 'asset_tag' => 'FIC-RACE',
        'brand' => 'Fictional brand', 'model' => 'Fictional model', 'status' => 'available',
    ])->assertSessionHasErrors($field);
    $this->assertDatabaseCount('equipment', 0);
})->with(['item_id', 'location_id']);

test('a tag claimed after validation produces a field error rather than a duplicate or server error', function () {
    $this->actingAs(User::factory()->administrator()->create());
    $item = Item::factory()->create(['tracking_type' => 'asset']);
    $location = Location::factory()->create();
    $this->app->afterResolving(StoreEquipmentRequest::class, function (StoreEquipmentRequest $request) use ($item, $location): void {
        Equipment::factory()->for($item)->for($location)->create(['asset_tag' => 'FIC-RACE']);
    });
    $this->post(route('equipment.store'), [
        'item_id' => $item->id, 'location_id' => $location->id, 'asset_tag' => 'FIC-RACE',
        'brand' => 'Fictional brand', 'model' => 'Fictional model', 'status' => 'available',
    ])->assertSessionHasErrors(['asset_tag' => 'This asset tag is already registered.']);
    $this->assertDatabaseCount('equipment', 1);
});
