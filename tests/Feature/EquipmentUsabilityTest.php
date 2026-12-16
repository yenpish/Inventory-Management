<?php

use App\EquipmentAssignmentManager;
use App\EquipmentLifecycleManager;
use App\Models\Equipment;
use App\Models\EquipmentEvent;
use App\Models\Item;
use App\Models\Location;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())->toBe(':memory:');
    $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
    $this->admin = User::factory()->administrator()->create();
    $this->actingAs($this->admin);
});

test('bulk archive wording refers to all selected records and makes no changes', function () {
    $units = Equipment::factory()->count(2)->create();
    $this->post(route('record-batches.preview'), ['kind' => 'equipment', 'ids' => $units->modelKeys(), 'action' => 'archive'])->assertOk()->assertSee('keep the records and history')->assertSee('restore them later');
    expect(Equipment::count())->toBe(2);
    $this->assertDatabaseCount('record_operations', 0);
});

test('restore confirmation does not promise to activate an inactive record', function () {
    $item = Item::factory()->create(['is_active' => false]);
    $item->delete();
    $this->post(route('record-batches.preview'), ['kind' => 'items', 'ids' => [$item->id], 'action' => 'restore'])->assertOk()->assertSee('Remove from Archive.')->assertDontSee('Return to active use.');
    expect($item->fresh()->is_active)->toBeFalse();
    expect($item->fresh()->trashed())->toBeTrue();
    $this->assertDatabaseCount('record_operations', 0);
});

test('empty catalogues omit bulk controls and equipment distinguishes filtered results', function () {
    foreach (['equipment', 'items', 'categories', 'locations', 'deleted-records'] as $kind) {
        $this->get(route($kind.'.index'))->assertOk()->assertDontSee('data-select-all', false)->assertDontSee('0 selected');
    }
    $this->get(route('equipment.index'))->assertSee('Register equipment')->assertSee('No equipment registered');
    $this->get(route('equipment.index', ['records' => 'archived']))->assertSee('No matching equipment')->assertDontSee('No equipment registered');
    Equipment::factory()->create();
    $this->get(route('equipment.index'))->assertSee('data-select-all', false);
    $this->get(route('equipment.index', ['q' => 'No-such-tag']))->assertSee('No matching equipment')->assertDontSee('data-select-all', false);
});

test('reversible confirmations explain consequences and use safe origin destinations', function () {
    $unit = Equipment::factory()->create();
    foreach (['archive', 'delete'] as $action) {
        $details = ['kind' => 'equipment', 'ids' => [$unit->id], 'action' => $action];
        $page = $this->post(route('record-batches.preview'), [...$details, 'origin' => 'detail'])->assertOk()->assertDontSee('Type CONFIRM');
        $page->assertSee('href="'.route('equipment.show', $unit).'"', false);
        if ($action === 'delete') {
            $page->assertSee('Deleted Items')->assertSee('You can restore it later.');
        }
        $this->post(route('record-batches.preview'), [...$details, 'origin' => 'listing', 'return_filters' => ['q' => 'USE']])->assertOk()->assertSee('href="'.route('equipment.index', ['q' => 'USE']).'"', false);
        $this->post(route('record-batches.preview'), [...$details, 'origin' => 'https://example.test'])->assertSessionHasErrors('origin');
    }
    $archive = $this->post(route('record-batches.preview'), ['kind' => 'equipment', 'ids' => [$unit->id], 'action' => 'archive']);
    $this->post(route('record-batches.store'), ['token' => $archive->viewData('token')])->assertSessionHasNoErrors();
    expect($unit->fresh()->trashed())->toBeTrue();
    $this->get(route('equipment.index'))->assertSee('No current equipment')->assertDontSee('No equipment registered');
    $this->get(route('equipment.show', $unit))->assertOk()->assertSee('Archived record.')->assertDontSee('Assign equipment');
    $restore = $this->post(route('record-batches.preview'), ['kind' => 'equipment', 'ids' => [$unit->id], 'action' => 'restore']);
    $this->post(route('record-batches.store'), ['token' => $restore->viewData('token')])->assertSessionHasNoErrors();
    expect($unit->fresh()->trashed())->toBeFalse();
});

test('new registrations record one immutable starting event without fabricating older actors', function () {
    $item = Item::factory()->create(['tracking_type' => 'asset']);
    $location = Location::factory()->create();
    $data = ['item_id' => $item->id, 'location_id' => $location->id, 'asset_tag' => 'FICTIONAL-01', 'brand' => 'Demo', 'model' => 'Laptop', 'status' => 'available'];
    $this->post(route('equipment.store'), $data)->assertSessionHasNoErrors();
    $unit = Equipment::sole();
    $event = $unit->events()->sole();
    expect($event->action)->toBe('registered')->and($event->user_id)->toBe($this->admin->id)->and($event->to_location_id)->toBe($location->id)->and($event->status_after)->toBe('available');
    $this->get(route('equipment.show', $unit))->assertOk()->assertSee('Registered')->assertSee($this->admin->name)->assertSee('Initial state: Available');
    $this->get(route('equipment.show', $unit))->assertOk();
    $this->post(route('equipment.store'), $data)->assertSessionHasErrors('asset_tag');
    expect(EquipmentEvent::count())->toBe(1);
    $legacy = Equipment::factory()->create();
    $this->get(route('equipment.show', $legacy))->assertOk()->assertSee('Registered')->assertSee('No operational activity yet');
    expect($legacy->events()->count())->toBe(0);
    $this->actingAs(User::factory()->create());
    $this->get(route('equipment.show', $unit))->assertOk()->assertDontSee('Assign equipment')->assertDontSee('Edit details');
    $this->post(route('equipment.store'), $data)->assertForbidden();
});

test('return appears before its assignment when both happen within one second', function () {
    $this->freezeTime();
    $unit = Equipment::factory()->create();
    $manager = app(EquipmentAssignmentManager::class);
    $assignment = $manager->assign($unit, 'Fictional Amina', null, $this->admin, (string) Str::uuid());
    $manager->returnEquipment($unit->fresh(), $assignment, $this->admin, (string) Str::uuid());
    $timeline = $this->get(route('equipment.show', $unit))->assertOk()->viewData('timeline');
    expect($timeline->pluck('kind')->all())->toBe(['Returned', 'Assigned']);
});

test('permanent deletion requires acknowledgement even without related history', function () {
    $unit = Equipment::factory()->create();
    $page = $this->post(route('record-batches.preview'), ['kind' => 'equipment', 'ids' => [$unit->id], 'action' => 'delete']);
    $this->post(route('record-batches.store'), ['token' => $page->viewData('token')])->assertSessionHasNoErrors();
    $page = $this->post(route('deleted-records.preview'), ['records' => ['equipment:'.$unit->id], 'action' => 'permanent'])->assertOk()->assertSee('cannot be recovered');
    $this->post(route('deleted-records.store'), ['token' => $page->viewData('token')])->assertSessionHasErrors('erase_history');
    expect(Equipment::withTrashed()->find($unit->id))->not->toBeNull();
    $this->post(route('deleted-records.store'), ['token' => $page->viewData('token'), 'erase_history' => '1'])->assertSessionHasNoErrors();
    expect(Equipment::withTrashed()->find($unit->id))->toBeNull();
});

test('registration history cannot be submitted as a lifecycle action', function () {
    $unit = Equipment::factory()->create();
    expect(fn () => app(EquipmentLifecycleManager::class)->record($unit, 'registered', null, 'Forged registration', $this->admin, (string) Str::uuid()))->toThrow(ValidationException::class);
    expect($unit->events()->count())->toBe(0);
});
