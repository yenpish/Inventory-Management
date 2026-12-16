<?php

use App\EquipmentAssignmentManager;
use App\Models\Equipment;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Location;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())->toBe(':memory:');
    $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
    $this->actingAs(User::factory()->administrator()->create());
});

test('rejected structured input can be redisplayed without a server error', function (string $scenario, string $field) {
    $location = Location::factory()->create();
    $stock = Item::factory()->create(['tracking_type' => 'stock']);
    $data = ['submission_key' => (string) Str::uuid(), 'reason' => 'Fictional verification'];
    if ($scenario === 'login') {
        auth()->logout();
        $form = route('login');
        $submit = route('login.store');
        $data += ['email' => 'fictional@example.test', 'password' => 'fictional-password'];
    } elseif (in_array($scenario, ['categories', 'items', 'locations'], true)) {
        $form = route('catalog.create', ['kind' => $scenario]);
        $submit = route('catalog.store', ['kind' => $scenario]);
        $data += ['code' => 'DEMO-NEW', 'name' => 'Fictional record', 'is_active' => '1', 'description' => 'Fictional description', 'item_category_id' => ItemCategory::factory()->create()->id, 'tracking_type' => 'stock', 'unit_of_measure' => 'box'];
    } elseif ($scenario === 'equipment') {
        $form = route('equipment.create');
        $submit = route('equipment.store');
        $data += ['item_id' => Item::factory()->create(['tracking_type' => 'asset'])->id, 'location_id' => $location->id, 'asset_tag' => 'DEMO-UNIT', 'brand' => 'Fictional', 'model' => 'Demo unit', 'status' => 'available'];
    } elseif ($scenario === 'transfer') {
        $form = route('transfers.create');
        $submit = route('transfers.store');
        $data += ['item_id' => $stock->id, 'from_location_id' => $location->id, 'to_location_id' => Location::factory()->create()->id, 'quantity' => '1'];
    } elseif ($scenario === 'count') {
        $form = route('counts.create');
        $submit = route('counts.preview');
        $data += ['item_id' => $stock->id, 'location_id' => $location->id, 'counted_quantity' => '1'];
    } elseif ($scenario === 'repair') {
        $unit = Equipment::factory()->create();
        $form = route('equipment.actions.create', [$unit, 'repair']);
        $submit = route('equipment.actions.store', [$unit, 'repair']);
        $data += ['location_id' => $location->id];
    } elseif ($scenario === 'replacement') {
        $unit = Equipment::factory()->create();
        app(EquipmentAssignmentManager::class)->assign($unit, 'Fictional recipient', null, auth()->user());
        $spare = Equipment::factory()->create(['item_id' => $unit->item_id]);
        $form = route('replacements.create', $unit);
        $submit = route('replacements.preview', $unit);
        $data += ['spare_id' => $spare->id, 'repair_location' => $location->id, 'spare_location' => $location->id, 'problem' => 'Fictional fault'];
    } else {
        throw new LogicException('Unknown test scenario.');
    }
    $data[$field] = ['invalid'];
    $page = $this->followingRedirects()->from($form)->post($submit, $data)->assertOk();
    if ($scenario === 'login') {
        $page->assertSee('email-error');
    } else {
        $page->assertSee('Please check the following:');
    }
    $this->assertDatabaseCount('stock_movements', 0);
    $this->assertDatabaseCount('stock_counts', 0);
    $this->assertDatabaseCount('equipment_events', 0);
    $this->assertDatabaseCount('equipment_assignments', $scenario === 'replacement' ? 1 : 0);
    if ($scenario === 'replacement') {
        expect($unit->fresh()->status)->toBe('assigned');
        expect($unit->fresh()->currentAssignment->recipient_name)->toBe('Fictional recipient');
    }
})->with([
    'login email' => ['login', 'email'],
    'category description' => ['categories', 'description'],
    'item category' => ['items', 'item_category_id'],
    'location parent' => ['locations', 'parent_id'],
    'equipment item' => ['equipment', 'item_id'],
    'equipment location' => ['equipment', 'location_id'],
    'transfer item' => ['transfer', 'item_id'],
    'transfer source' => ['transfer', 'from_location_id'],
    'transfer destination' => ['transfer', 'to_location_id'],
    'count item' => ['count', 'item_id'],
    'count location' => ['count', 'location_id'],
    'repair location' => ['repair', 'location_id'],
    'repair reason' => ['repair', 'reason'],
    'replacement spare' => ['replacement', 'spare_id'],
    'replacement repair location' => ['replacement', 'repair_location'],
    'replacement spare location' => ['replacement', 'spare_location'],
]);

test('valid stock operation context remains selected after redisplay safeguards', function () {
    $item = Item::factory()->create(['tracking_type' => 'stock']);
    $location = Location::factory()->create();
    foreach ([route('transfers.create', ['item' => $item->id, 'from_location_id' => $location->id]) => 'from_location_id', route('counts.create', ['item' => $item->id, 'location' => $location->id]) => 'location_id'] as $url => $locationField) {
        $page = $this->get($url)->assertOk();
        $document = new DOMDocument;
        @$document->loadHTML($page->getContent());
        $xpath = new DOMXPath($document);
        expect($xpath->query('//select[@id="item_id"]/option[@selected and @value="'.$item->id.'"]')->length)->toBe(1);
        expect($xpath->query('//select[@id="'.$locationField.'"]/option[@selected and @value="'.$location->id.'"]')->length)->toBe(1);
    }
    $this->assertDatabaseCount('stock_movements', 0);
});
