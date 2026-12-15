<?php

use App\Models\Item;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\User;
use App\RecordBatchManager;
use App\StockManager;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())->toBe(':memory:');
    $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
    $this->actor = User::factory()->administrator()->create();
    $this->paper = Item::factory()->create(['tracking_type' => 'stock', 'code' => 'DEMO-PAPER', 'name' => 'Fictional paper', 'unit_of_measure' => 'ream']);
    $this->toner = Item::factory()->create(['tracking_type' => 'stock', 'code' => 'DEMO-TONER', 'name' => 'Fictional toner', 'unit_of_measure' => 'cartridge']);
    $this->office = Location::factory()->create(['name' => 'Fictional office']);
    $this->paperBalance = StockBalance::factory()->create(['item_id' => $this->paper->id, 'location_id' => $this->office->id, 'quantity' => '10.5000', 'minimum_quantity' => '5']);
    $this->tonerBalance = StockBalance::factory()->create(['item_id' => $this->toner->id, 'location_id' => $this->office->id, 'quantity' => '4.1234']);
    $this->data = ['location_id' => $this->office->id, 'submission_key' => (string) Str::uuid(), 'reference' => 'DEMO-REQ-001', 'reason' => 'Fictional office supplies', 'rows' => [['item_id' => $this->paper->id, 'quantity' => '2.25'], ['item_id' => $this->toner->id, 'quantity' => '0.1234']]];
    $this->actingAs($this->actor);
});

test('issue entry is inside the existing issue form and options are location specific', function () {
    $other = Location::factory()->create();
    $elsewhere = Item::factory()->create(['tracking_type' => 'stock', 'name' => 'Elsewhere only']);
    StockBalance::factory()->create(['item_id' => $elsewhere->id, 'location_id' => $other->id, 'quantity' => '3']);
    $this->get(route('stock.create', ['operation' => 'issue', 'location' => $this->office->id]))->assertOk()->assertSee(route('issue-batches.create', ['location' => $this->office->id]), false);
    $this->get(route('balances.index'))->assertOk()->assertDontSee('Issue multiple items');
    $this->get(route('issue-batches.create', ['location' => $this->office->id]))->assertOk()->assertViewHas('balances', fn ($rows) => $rows->pluck('item_id')->all() === [$this->paper->id, $this->toner->id])->assertDontSee('@endif');
    $this->get(route('issue-batches.create', ['location' => $other->id]))->assertOk()->assertViewHas('balances', fn ($rows) => $rows->pluck('item_id')->all() === [$elsewhere->id])->assertViewHas('draft', fn ($draft) => $draft['rows'] === []);
});

test('opening preview editing refresh and cancellation do not write inventory', function () {
    $writes = [];
    DB::listen(function (QueryExecuted $query) use (&$writes): void {
        if (preg_match('/\A(?:insert|update|delete)/i', $query->sql)) {
            $writes[] = $query->sql;
        }
    });
    $this->get(route('issue-batches.create'))->assertOk();
    foreach (range(1, 2) as $attempt) {
        $review = $this->post(route('issue-batches.preview'), $this->data)->assertOk()->assertSee('Confirm issue')->assertSee('8.25')->assertSee('4')->assertDontSee('@endif')->viewData('token');
        $this->post(route('issue-batches.edit'), ['token' => $review])->assertOk()->assertSee('value="2.25"', false)->assertSee('DEMO-REQ-001')->assertSee('Fictional office supplies');
        $this->get(route('balances.index'))->assertOk();
    }
    expect($writes)->toBe([]);
    $this->assertDatabaseCount('record_operations', 0);
    $this->assertDatabaseCount('stock_movements', 0);
});

test('multiple issue records exact quantities audit details unchanged minimums and linked history', function () {
    $this->travelTo(now()->startOfSecond());
    $page = $this->post(route('issue-batches.preview'), $this->data)->assertOk();
    $this->post(route('issue-batches.store'), ['token' => $page->viewData('token')])->assertSessionHasNoErrors()->assertRedirectToRoute('issue-batches.show', $this->data['submission_key']);
    expect($this->paperBalance->fresh()->quantity)->toBe('8.2500')->and($this->tonerBalance->fresh()->quantity)->toBe('4.0000')->and($this->paperBalance->fresh()->minimum_quantity)->toBe('5.0000');
    $movements = StockMovement::orderBy('id')->get();
    expect($movements)->toHaveCount(2)->and($movements[0]->quantity_before)->toBe('10.5000')->and($movements[0]->quantity_after)->toBe('8.2500')->and($movements[0]->quantity_change)->toBe('-2.2500')->and($movements[1]->quantity_change)->toBe('-0.1234');
    foreach ($movements as $movement) {
        expect($movement->type)->toBe('issue')->and($movement->location_id)->toBe($this->office->id)->and($movement->user_id)->toBe($this->actor->id)->and($movement->reference)->toBe('DEMO-REQ-001')->and($movement->reason)->toBe('Multiple-item issue '.$this->data['submission_key']."\nFictional office supplies")->and($movement->occurred_at->equalTo(now()))->toBeTrue();
    }
    $this->assertDatabaseCount('record_operations', 1);
    $this->get(route('issue-batches.show', $this->data['submission_key']))->assertOk()->assertSee('2 items issued')->assertSee('Issued together')->assertSee('Fictional office supplies')->assertDontSee('@endif');
    $this->get(route('movements.index', ['q' => $this->data['submission_key']]))->assertOk()->assertViewHas('movements', fn ($rows) => $rows->total() === 2);
});

test('insufficient row blocks all deductions and preserves the full draft', function () {
    $this->data['rows'][1]['quantity'] = '5';
    $this->followingRedirects()->from(route('issue-batches.create', ['location' => $this->office->id]))->post(route('issue-batches.preview'), $this->data)->assertOk()->assertSee('value="2.25"', false)->assertSee('value="5"', false)->assertSee('DEMO-REQ-001')->assertSee('Insufficient stock at this location.');
    expect($this->paperBalance->fresh()->quantity)->toBe('10.5000');
    $this->assertDatabaseCount('stock_movements', 0);
    $this->assertDatabaseCount('record_operations', 0);
});

test('invalid row quantities reject the whole request', function (mixed $quantity) {
    $this->data['rows'][1]['quantity'] = $quantity;
    $this->post(route('issue-batches.preview'), $this->data)->assertSessionHasErrors('rows.1.quantity');
    expect($this->paperBalance->fresh()->quantity)->toBe('10.5000');
    $this->assertDatabaseCount('stock_movements', 0);
})->with(['zero' => '0', 'decimal zero' => '00.0000', 'negative' => '-1', 'exponent' => '1e2', 'too precise' => '0.00001', 'overflow' => '100000000000000', 'malformed' => '1,5', 'missing' => '', 'array' => [[]]]);

test('duplicates empty rows and unknown row fields cannot be silently discarded', function () {
    $duplicate = $this->data;
    $duplicate['rows'][1]['item_id'] = (string) $this->paper->id;
    $this->post(route('issue-batches.preview'), $duplicate)->assertSessionHasErrors('rows.1.item_id');
    $this->post(route('issue-batches.preview'), [...$this->data, 'rows' => []])->assertSessionHasErrors('rows');
    $this->data['rows'][1]['unexpected'] = 'ignore me';
    $this->post(route('issue-batches.preview'), $this->data)->assertSessionHasErrors('rows.1');
    $this->assertDatabaseCount('stock_movements', 0);
});

test('inactive archived deleted asset missing and wrong location stock are rejected', function (string $state) {
    match ($state) {
        'inactive item' => $this->paper->update(['is_active' => false]),
        'archived item' => $this->paper->delete(),
        'deleted item' => $this->paper->forceFill(['removed_at' => now(), 'deleted_at' => now()])->save(),
        'asset' => DB::table('items')->where('id', $this->paper->id)->update(['tracking_type' => 'asset']),
        'inactive location' => $this->office->update(['is_active' => false]),
        'archived location' => $this->office->delete(),
        'unknown location' => $this->data['location_id'] = 999999,
        'other location' => $this->data['location_id'] = Location::factory()->create()->id,
        'missing item' => $this->data['rows'][0]['item_id'] = 999999,
    };
    $this->post(route('issue-batches.preview'), $this->data)->assertSessionHasErrors();
    expect($this->paperBalance->fresh()->quantity)->toBe('10.5000');
    $this->assertDatabaseCount('stock_movements', 0);
})->with(['inactive item', 'archived item', 'deleted item', 'asset', 'inactive location', 'archived location', 'unknown location', 'other location', 'missing item']);

test('stale confirmation fails atomically and returns an editable draft', function (string $change) {
    $token = $this->post(route('issue-batches.preview'), $this->data)->assertOk()->viewData('token');
    match ($change) {
        'quantity' => app(StockManager::class)->issue($this->toner, $this->office, '4', $this->actor),
        'item' => $this->toner->update(['is_active' => false]),
        'location' => $this->office->update(['is_active' => false]),
        'archive' => $this->toner->delete(),
        'minimum' => $this->tonerBalance->forceFill(['minimum_quantity' => '3'])->save(),
    };
    $before = StockMovement::count();
    $this->post(route('issue-batches.store'), ['token' => $token])->assertUnprocessable()->assertSee('Nothing was issued.')->assertSee('DEMO-REQ-001');
    expect($this->paperBalance->fresh()->quantity)->toBe('10.5000');
    $this->assertDatabaseCount('stock_movements', $before);
    $this->assertDatabaseCount('record_operations', 0);
})->with(['quantity', 'item', 'location', 'archive', 'minimum']);

test('a late movement failure rolls back earlier deductions history and ledger', function () {
    $token = $this->post(route('issue-batches.preview'), $this->data)->assertOk()->viewData('token');
    StockMovement::creating(function (StockMovement $movement): void {
        if ($movement->type === 'issue' && $movement->item_id === $this->toner->id) {
            throw ValidationException::withMessages(['quantity' => 'Fictional late rejection.']);
        }
    });
    try {
        $this->post(route('issue-batches.store'), ['token' => $token])->assertUnprocessable()->assertSee('Fictional late rejection.');
        expect($this->paperBalance->fresh()->quantity)->toBe('10.5000')->and($this->tonerBalance->fresh()->quantity)->toBe('4.1234');
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertDatabaseCount('record_operations', 0);
    } finally {
        StockMovement::flushEventListeners();
        StockMovement::clearBootedModels();
    }
});

test('repeated confirmations and old form resubmissions never issue stock twice', function () {
    $first = $this->post(route('issue-batches.preview'), $this->data)->viewData('token');
    $second = $this->post(route('issue-batches.preview'), $this->data)->viewData('token');
    foreach ([$first, $second, $first] as $token) {
        $this->post(route('issue-batches.store'), ['token' => $token])->assertSessionHasNoErrors()->assertRedirectToRoute('issue-batches.show', $this->data['submission_key']);
    }
    app(StockManager::class)->issue($this->paper, $this->office, '8.25', $this->actor);
    $this->post(route('issue-batches.preview'), $this->data)->assertRedirectToRoute('issue-batches.show', $this->data['submission_key']);
    $this->data['rows'][0]['quantity'] = '1';
    $this->post(route('issue-batches.preview'), $this->data)->assertSessionHasErrors('submission_key');
    expect($this->paperBalance->fresh()->quantity)->toBe('0.0000');
    $this->assertDatabaseCount('stock_movements', 3);
    $this->assertDatabaseCount('record_operations', 1);
});

test('competing reviewed details with the same form key cannot both commit', function () {
    $first = $this->post(route('issue-batches.preview'), $this->data)->viewData('token');
    $this->data['reference'] = 'Different reference';
    $second = $this->post(route('issue-batches.preview'), $this->data)->viewData('token');
    $this->post(route('issue-batches.store'), ['token' => $first])->assertSessionHasNoErrors();
    $this->post(route('issue-batches.store'), ['token' => $second])->assertUnprocessable()->assertSee('already used with different details');
    $this->assertDatabaseCount('stock_movements', 2);
});

test('tampered cross user expired and wrong purpose confirmations cannot change stock', function () {
    $token = $this->post(route('issue-batches.preview'), $this->data)->viewData('token');
    $this->post(route('issue-batches.store'), ['token' => $token, 'rows' => $this->data['rows']])->assertSessionHasErrors('rows');
    $this->post(route('issue-batches.store'), ['token' => $token.'tampered'])->assertSessionHasErrors('operation');
    $this->actingAs(User::factory()->administrator()->create())->post(route('issue-batches.store'), ['token' => $token])->assertSessionHasErrors('operation');
    $this->actingAs($this->actor);
    $wrong = app(RecordBatchManager::class)->seal($this->actor, ['purpose' => 'other']);
    $this->post(route('issue-batches.store'), ['token' => $wrong])->assertUnprocessable();
    $this->travel(31)->minutes();
    $this->post(route('issue-batches.store'), ['token' => $token])->assertSessionHasErrors('operation');
    $this->assertDatabaseCount('stock_movements', 0);
});

test('all multiple issue actions require administrator permission', function () {
    $token = $this->post(route('issue-batches.preview'), $this->data)->viewData('token');
    auth()->logout();
    foreach (['issue-batches.create', 'issue-batches.show'] as $name) {
        $this->get(route($name, $name === 'issue-batches.show' ? $this->data['submission_key'] : []))->assertRedirectToRoute('login');
    }
    foreach (['issue-batches.preview', 'issue-batches.edit', 'issue-batches.store'] as $name) {
        $this->post(route($name), ['token' => $token])->assertRedirectToRoute('login');
    }
    $this->actingAs(User::factory()->create());
    foreach (['issue-batches.create', 'issue-batches.show'] as $name) {
        $this->get(route($name, $name === 'issue-batches.show' ? $this->data['submission_key'] : []))->assertForbidden();
    }
    foreach (['issue-batches.preview', 'issue-batches.edit', 'issue-batches.store'] as $name) {
        $this->post(route($name), ['token' => $token])->assertForbidden();
    }
    $this->assertDatabaseCount('stock_movements', 0);
});

test('single item issue remains independent and zero balances disappear from multiple selection', function () {
    $this->post(route('stock.store', ['operation' => 'issue']), ['item_id' => $this->paper->id, 'location_id' => $this->office->id, 'quantity' => '10.5', 'submission_key' => (string) Str::uuid(), 'reason' => 'Ordinary issue'])->assertSessionHasNoErrors();
    expect($this->paperBalance->fresh()->quantity)->toBe('0.0000');
    $this->get(route('issue-batches.create', ['location' => $this->office->id]))->assertOk()->assertViewHas('balances', fn ($rows) => $rows->pluck('item_id')->all() === [$this->toner->id]);
    $this->assertDatabaseCount('stock_movements', 1);
    $this->assertDatabaseCount('record_operations', 0);
});

test('new issue screens keep Current Stock active in both navigation layouts', function () {
    $page = $this->get(route('issue-batches.create'))->assertOk();
    $document = new DOMDocument;
    @$document->loadHTML($page->getContent());
    $xpath = new DOMXPath($document);
    expect($xpath->query('//a[@href="'.route('balances.index').'" and @aria-current="page"]')->length)->toBe(2);
});

test('empty locations and limits have useful feedback and cannot record a partial issue', function () {
    $empty = Location::factory()->create();
    $this->get(route('issue-batches.create', ['location' => $empty->id]))->assertOk()->assertSee('No stock available at this location.')->assertSee(route('stock.create', ['operation' => 'receive', 'location' => $empty->id]), false);
    $this->post(route('issue-batches.preview'), [...$this->data, 'rows' => array_fill(0, 101, $this->data['rows'][0])])->assertSessionHasErrors('rows');
    $this->post(route('issue-batches.preview'), [...$this->data, 'reference' => str_repeat('x', 256)])->assertSessionHasErrors('reference');
    $this->post(route('issue-batches.preview'), [...$this->data, 'reason' => str_repeat('x', 5001)])->assertSessionHasErrors('reason');
    $this->get(route('issue-batches.show', (string) Str::uuid()))->assertNotFound();
    $this->assertDatabaseCount('record_operations', 0);
    $this->assertDatabaseCount('stock_movements', 0);
});

test('archived dependencies are not offered as available stock', function () {
    $this->paper->delete();
    $this->get(route('issue-batches.create', ['location' => $this->office->id]))->assertOk()->assertViewHas('balances', fn ($rows) => $rows->pluck('item_id')->all() === [$this->toner->id]);
});

test('malformed shared fields redisplay validation without losing the item rows', function (string $field) {
    $this->data[$field] = ['invalid'];
    $this->followingRedirects()->from(route('issue-batches.create'))->post(route('issue-batches.preview'), $this->data)->assertOk()->assertSee('Please check the following:')->assertSee('value="2.25"', false);
    $this->assertDatabaseCount('stock_movements', 0);
})->with(['reference', 'reason']);
