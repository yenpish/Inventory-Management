<?php

use App\EquipmentAssignmentManager;
use App\EquipmentLifecycleManager;
use App\EquipmentReplacementManager;
use App\Models\Equipment;
use App\Models\EquipmentReplacement;
use App\Models\Item;
use App\Models\Location;
use App\Models\User;
use App\RecordBatchManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())->toBe(':memory:');
    $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
    $this->admin = User::factory()->administrator()->create();
    $this->actingAs($this->admin);
    $this->branch = Location::factory()->create(['name' => 'Fictional Branch']);
    $this->store = Location::factory()->create(['name' => 'Fictional Store']);
    $this->repair = Location::factory()->create(['name' => 'Fictional Repair Room']);
    $asset = Item::factory()->create(['tracking_type' => 'asset']);
    $this->faulty = Equipment::factory()->create(['item_id' => $asset->id, 'location_id' => $this->branch->id]);
    $this->spare = Equipment::factory()->create(['item_id' => $asset->id, 'location_id' => $this->store->id]);
    $this->assignment = app(EquipmentAssignmentManager::class)->assign($this->faulty, 'Fictional Daniel', 'Demo Operations', $this->admin, (string) Str::uuid());
    $this->details = ['spare_id' => $this->spare->id, 'repair_location' => $this->repair->id, 'spare_location' => $this->branch->id, 'problem' => 'Fictional keyboard failure', 'reason' => 'Fictional branch replacement'];
});

test('replacement selection excludes archived spare dependencies', function (string $dependency) {
    ($dependency === 'location' ? $this->store : $this->spare->item)->delete();
    $this->get(route('replacements.create', $this->faulty))->assertOk()
        ->assertViewHas('spares', fn ($spares) => ! $spares->contains('id', $this->spare->id));
})->with(['location', 'item']);

test('replacement atomically returns repairs moves and reassigns distinct devices with linked history', function () {
    $this->get(route('equipment.show', $this->faulty))->assertOk()->assertSee('Replace equipment');
    $this->get(route('replacements.create', $this->faulty))->assertOk()->assertSee($this->spare->asset_tag);
    $preview = $this->post(route('replacements.preview', $this->faulty), $this->details)->assertOk()->assertSee($this->faulty->asset_tag)->assertSee($this->spare->asset_tag)->assertSee('Fictional Daniel');
    $payload = ['token' => $preview->viewData('token'), 'handover_confirmed' => '1'];
    $this->post(route('replacements.store'), $payload)->assertSessionHasNoErrors();
    $this->post(route('replacements.store'), $payload)->assertSessionHasNoErrors();
    expect($this->faulty->fresh()->status)->toBe('maintenance')->and($this->faulty->fresh()->location_id)->toBe($this->repair->id);
    expect($this->assignment->fresh()->returned_by)->toBe($this->admin->id);
    expect($this->spare->fresh()->status)->toBe('assigned')->and($this->spare->fresh()->location_id)->toBe($this->branch->id);
    expect($this->spare->fresh()->currentAssignment->recipient_name)->toBe('Fictional Daniel');
    $replacement = EquipmentReplacement::sole();
    expect($replacement->returned_assignment_id)->toBe($this->assignment->id);
    expect($replacement->repairEvent->equipment_id)->toBe($this->faulty->id);
    expect($replacement->spareTransferEvent->equipment_id)->toBe($this->spare->id);
    $this->assertDatabaseCount('equipment_assignments', 2);
    $this->assertDatabaseCount('equipment_events', 2);
    $this->get(route('replacements.show', $replacement))->assertOk()->assertSee('Fictional keyboard failure')->assertSee($this->faulty->asset_tag)->assertSee($this->spare->asset_tag);
    $this->get(route('equipment.show', $this->faulty))->assertSee('Replacement #'.$replacement->id);
    // A completed request cannot repeat its handover after both devices change again.
    $manager = app(EquipmentAssignmentManager::class);
    $manager->returnEquipment($this->spare, $this->spare->fresh()->currentAssignment, $this->admin);
    app(EquipmentLifecycleManager::class)->record($this->faulty, 'complete-repair', null, 'Fictional repair complete', $this->admin, (string) Str::uuid());
    $manager->assign($this->faulty, 'Fictional new recipient', null, $this->admin);
    $this->post(route('replacements.store'), $payload)->assertSessionHasNoErrors();
    expect($this->faulty->fresh()->currentAssignment->recipient_name)->toBe('Fictional new recipient');
    expect($this->spare->fresh()->status)->toBe('available');
    $this->assertDatabaseCount('equipment_replacements', 1);
});

test('keep current destinations records no implicit spare transfer and changed replay details are rejected', function () {
    $preview = $this->post(route('replacements.preview', $this->faulty), [...$this->details, 'repair_location' => '', 'spare_location' => ''])->assertOk();
    $this->post(route('replacements.store'), ['token' => $preview->viewData('token')])->assertSessionHasErrors('handover_confirmed');
    $this->post(route('replacements.store'), ['token' => $preview->viewData('token'), 'handover_confirmed' => '1'])->assertSessionHasNoErrors();
    expect($this->faulty->fresh()->location_id)->toBe($this->branch->id)->and($this->spare->fresh()->location_id)->toBe($this->store->id);
    expect(EquipmentReplacement::sole()->spare_transfer_event_id)->toBeNull();
    $scope = app(RecordBatchManager::class)->open($this->admin, $preview->viewData('token'));
    $scope['reason'] = 'Changed intent';
    expect(fn () => app(EquipmentReplacementManager::class)->confirm($this->admin, $scope))->toThrow(ValidationException::class);
});

test('a claimed spare or changed recipient rejects an unconfirmed replacement without partial return', function () {
    $preview = $this->post(route('replacements.preview', $this->faulty), $this->details)->assertOk();
    app(EquipmentAssignmentManager::class)->assign($this->spare, 'Another fictional recipient', null, $this->admin);
    $this->post(route('replacements.store'), ['token' => $preview->viewData('token'), 'handover_confirmed' => '1'])->assertSessionHasErrors('equipment');
    expect($this->assignment->fresh()->returned_at)->toBeNull();
    $this->assertDatabaseCount('equipment_replacements', 0);
    $this->assertDatabaseCount('equipment_events', 0);
});

test('an assignment cycle invalidates the reviewed custody even when status is assigned again', function () {
    $preview = $this->post(route('replacements.preview', $this->faulty), $this->details)->assertOk();
    $manager = app(EquipmentAssignmentManager::class);
    $manager->returnEquipment($this->faulty, $this->assignment, $this->admin);
    $new = $manager->assign($this->faulty, 'New fictional recipient', null, $this->admin);
    $this->post(route('replacements.store'), ['token' => $preview->viewData('token'), 'handover_confirmed' => '1'])->assertSessionHasErrors('equipment');
    expect($new->fresh()->returned_at)->toBeNull();
    $this->assertDatabaseCount('equipment_replacements', 0);
});

test('replacement validation rejects self wrong item inactive parents and unavailable destinations', function () {
    $this->post(route('replacements.preview', $this->faulty), [...$this->details, 'spare_id' => $this->faulty->id])->assertSessionHasErrors('equipment');
    $wrong = Equipment::factory()->create();
    $this->post(route('replacements.preview', $this->faulty), [...$this->details, 'spare_id' => $wrong->id])->assertSessionHasErrors('equipment');
    $this->repair->delete();
    $this->post(route('replacements.preview', $this->faulty), $this->details)->assertSessionHasErrors('location_id');
    $this->faulty->item->update(['is_active' => false]);
    $this->post(route('replacements.preview', $this->faulty), $this->details)->assertSessionHasErrors('equipment');
});

test('failure after nested handover operations rolls back both devices all history and the result', function () {
    $preview = $this->post(route('replacements.preview', $this->faulty), $this->details)->assertOk();
    $scope = app(RecordBatchManager::class)->open($this->admin, $preview->viewData('token'));
    DB::listen(function ($query): void {
        if (str_starts_with(strtolower($query->sql), 'insert') && str_contains($query->sql, 'equipment_replacements')) {
            throw new RuntimeException('Simulated replacement record failure');
        }
    });
    expect(fn () => app(EquipmentReplacementManager::class)->confirm($this->admin, $scope))->toThrow(RuntimeException::class);
    expect($this->faulty->fresh()->status)->toBe('assigned')->and($this->spare->fresh()->status)->toBe('available');
    expect($this->assignment->fresh()->returned_at)->toBeNull();
    $this->assertDatabaseCount('equipment_assignments', 1);
    $this->assertDatabaseCount('equipment_events', 0);
    $this->assertDatabaseCount('equipment_replacements', 0);
    $this->assertDatabaseCount('record_operations', 0);
});

test('viewers inspect replacement history but cannot initiate a handover or rewrite evidence', function () {
    $replacement = EquipmentReplacement::factory()->create();
    expect(fn () => $replacement->update(['reason' => 'Rewritten']))->toThrow(LogicException::class);
    $this->actingAs(User::factory()->create());
    $this->get(route('replacements.index'))->assertOk()->assertSee('Replacement #'.$replacement->id);
    $this->get(route('replacements.show', $replacement))->assertOk();
    $this->get(route('replacements.create', $this->faulty))->assertForbidden();
    $this->post(route('replacements.preview', $this->faulty), [])->assertForbidden();
    $this->post(route('replacements.store'), [])->assertForbidden();
});
