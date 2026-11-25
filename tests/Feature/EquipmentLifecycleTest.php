<?php

use App\EquipmentAssignmentManager;
use App\EquipmentLifecycleManager;
use App\Models\Equipment;
use App\Models\Location;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())->toBe(':memory:');
    $this->artisan('migrate', ['--database' => 'sqlite', '--no-interaction' => true])->assertSuccessful();
    $this->actor = User::factory()->administrator()->create();
    $this->unit = Equipment::factory()->create();
    $this->destination = Location::factory()->create(['name' => 'Fictional branch']);
    $this->actingAs($this->actor);
});

test('equipment moves from storage through branch breakdown repair and usable spare without losing identity', function () {
    $tag = $this->unit->asset_tag;
    $storage = $this->unit->location;
    $repair = Location::factory()->create(['name' => 'Fictional repair room']);
    $manager = app(EquipmentLifecycleManager::class);
    $assignmentManager = app(EquipmentAssignmentManager::class);
    $key = (string) Str::uuid();
    $data = ['location_id' => $this->destination->id, 'reason' => 'Branch distribution', 'submission_key' => $key];
    $this->get(route('equipment.actions.create', [$this->unit, 'transfer']))->assertOk()->assertSee('Location changes only');
    $this->post(route('equipment.actions.store', [$this->unit, 'transfer']), $data)->assertSessionHasNoErrors();
    expect($this->unit->fresh()->location_id)->toBe($this->destination->id);
    $assignment = $assignmentManager->assign($this->unit, 'Fictional recipient', null, $this->actor);
    expect(fn () => $manager->record($this->unit, 'repair', $repair, 'Broken screen', $this->actor, (string) Str::uuid()))->toThrow(ValidationException::class);
    $assignmentManager->returnEquipment($this->unit, $assignment, $this->actor);
    $manager->record($this->unit, 'repair', $repair, 'Broken screen', $this->actor, (string) Str::uuid());
    expect($this->unit->fresh()->status)->toBe('maintenance')->and($this->unit->fresh()->location_id)->toBe($repair->id);
    expect(fn () => $assignmentManager->assign($this->unit, 'Other demo recipient', null, $this->actor))->toThrow(ValidationException::class);
    $manager->record($this->unit, 'complete-repair', $storage, 'Screen replaced and tested', $this->actor, (string) Str::uuid());
    expect($this->unit->fresh()->status)->toBe('available')->and($this->unit->fresh()->asset_tag)->toBe($tag)->and($this->unit->fresh()->location_id)->toBe($storage->id);
    $this->post(route('equipment.actions.store', [$this->unit, 'transfer']), $data)->assertSessionHasNoErrors()->assertSessionHas('status', 'Already recorded. No equipment changed.');
    expect($this->unit->fresh()->location_id)->toBe($storage->id);
    $this->assertDatabaseCount('equipment_events', 3);
    $this->get(route('equipment.show', $this->unit))->assertOk()->assertSee('Screen replaced and tested')->assertSee('Broken screen')->assertSee('Fictional recipient')->assertDontSee('@endif');
    $this->post(route('equipment.actions.store', [$this->unit, 'transfer']), [...$data, 'reason' => 'Changed'])->assertSessionHasErrors('submission_key');
});

test('physical transfer preserves custody and retired and disposed equipment stay out of use', function () {
    $assignments = app(EquipmentAssignmentManager::class);
    $manager = app(EquipmentLifecycleManager::class);
    $assignment = $assignments->assign($this->unit, 'Demo custodian', null, $this->actor);
    $manager->record($this->unit, 'transfer', $this->destination, 'Physical move only', $this->actor, (string) Str::uuid());
    expect($this->unit->fresh()->status)->toBe('assigned')->and($this->unit->currentAssignment()->sole()->id)->toBe($assignment->id);
    expect(fn () => $manager->record($this->unit, 'retire', null, 'Old', $this->actor, (string) Str::uuid()))->toThrow(ValidationException::class);
    $assignments->returnEquipment($this->unit, $assignment, $this->actor);
    $key = (string) Str::uuid();
    $manager->record($this->unit, 'retire', null, 'Beyond economical repair', $this->actor, $key);
    $manager->record($this->unit, 'dispose', null, 'Disposal recorded', $this->actor, (string) Str::uuid());
    $retry = $manager->record($this->unit, 'retire', null, 'Beyond economical repair', $this->actor, $key);
    expect($retry->submissionReplayed)->toBeTrue()->and($this->unit->fresh()->status)->toBe('disposed');
    expect(fn () => $manager->record($this->unit, 'complete-repair', null, 'Wrong', $this->actor, (string) Str::uuid()))->toThrow(ValidationException::class);
    expect(fn () => $assignments->assign($this->unit, 'Demo', null, $this->actor))->toThrow(ValidationException::class);
    expect($this->unit->assignments()->count())->toBe(1);
});

test('equipment actions reject invalid state destination and inactive or archived records', function (string $invalid) {
    $target = $this->destination;
    $action = 'transfer';
    if ($invalid === 'same location') {
        $target = $this->unit->location;
    }
    if ($invalid === 'no location') {
        $target = null;
    }
    if ($invalid === 'inactive destination') {
        $target->update(['is_active' => false]);
    }
    if ($invalid === 'archived destination') {
        $target->delete();
    }
    if ($invalid === 'archived item') {
        $this->unit->item->delete();
    }
    if ($invalid === 'archived equipment') {
        $this->unit->delete();
    }
    if ($invalid === 'complete before repair') {
        $action = 'complete-repair';
        $target = null;
    }
    expect(fn () => app(EquipmentLifecycleManager::class)->record($this->unit, $action, $target, 'Demo reason', $this->actor, (string) Str::uuid()))->toThrow(ValidationException::class);
    $this->assertDatabaseCount('equipment_events', 0);
})->with(['same location', 'no location', 'inactive destination', 'archived destination', 'archived item', 'archived equipment', 'complete before repair']);

test('actions are admin only validate input and history remains visible to viewers', function () {
    $url = route('equipment.actions.store', [$this->unit, 'repair']);
    $this->post($url, [])->assertSessionHasErrors(['reason', 'submission_key']);
    $this->post(route('equipment.actions.store', [$this->unit, 'transfer']), ['reason' => 'Demo', 'location_id' => 999999, 'submission_key' => (string) Str::uuid()])->assertSessionHasErrors('location_id');
    $this->actingAs(User::factory()->create());
    $this->get(route('equipment.actions.create', [$this->unit, 'repair']))->assertForbidden();
    $this->post($url, [])->assertForbidden();
    $this->get(route('equipment.show', $this->unit))->assertOk()->assertDontSee('Send for repair');
});

test('lifecycle events and token ledger roll back if state save fails and Eloquent cannot silently move equipment', function () {
    expect(fn () => $this->unit->update(['location_id' => $this->destination->id]))->toThrow(ValidationException::class);
    $this->unit->refresh();
    expect(fn () => $this->unit->update(['status' => 'retired']))->toThrow(ValidationException::class);
    $this->unit->refresh();
    Equipment::updating(function (): never {
        throw new RuntimeException('Simulated failure');
    });
    expect(fn () => app(EquipmentLifecycleManager::class)->record($this->unit, 'repair', $this->destination, 'Demo problem', $this->actor, (string) Str::uuid()))->toThrow(RuntimeException::class);
    $this->assertDatabaseCount('equipment_events', 0);
    $this->assertDatabaseCount('equipment_submissions', 0);
    expect($this->unit->fresh()->status)->toBe('available');
});

test('assignment and lifecycle submission keys share one namespace and history is immutable', function () {
    $key = (string) Str::uuid();
    $assignment = app(EquipmentAssignmentManager::class)->assign($this->unit, 'Demo Person', null, $this->actor, $key);
    expect(fn () => app(EquipmentLifecycleManager::class)->record($this->unit, 'transfer', $this->destination, 'Move', $this->actor, $key))->toThrow(ValidationException::class);
    app(EquipmentAssignmentManager::class)->returnEquipment($this->unit, $assignment, $this->actor);
    $eventKey = (string) Str::uuid();
    $event = app(EquipmentLifecycleManager::class)->record($this->unit, 'repair', null, 'Demo problem', $this->actor, $eventKey);
    expect(fn () => app(EquipmentAssignmentManager::class)->assign($this->unit, 'Demo Person', null, $this->actor, $eventKey))->toThrow(ValidationException::class);
    expect(fn () => $event->delete())->toThrow(LogicException::class);
    $event->reason = 'Changed';
    expect(fn () => $event->save())->toThrow(LogicException::class);
});

test('a spare replaces a broken branch unit while both equipment identities and histories remain distinct', function () {
    $spare = Equipment::factory()->create();
    $assignments = app(EquipmentAssignmentManager::class);
    $lifecycle = app(EquipmentLifecycleManager::class);
    $repairLocation = Location::factory()->create(['name' => 'Fictional repair workshop']);
    $lifecycle->record($this->unit, 'transfer', $this->destination, 'Branch deployment', $this->actor, (string) Str::uuid());
    $broken = $assignments->assign($this->unit, 'Fictional branch employee', null, $this->actor);
    $assignments->returnEquipment($this->unit, $broken, $this->actor);
    $lifecycle->record($this->unit, 'repair', $repairLocation, 'Keyboard failure', $this->actor, (string) Str::uuid());
    $lifecycle->record($spare, 'transfer', $this->destination, 'Replacement spare', $this->actor, (string) Str::uuid());
    $replacement = $assignments->assign($spare, 'Fictional branch employee', null, $this->actor);
    expect($this->unit->fresh()->status)->toBe('maintenance')->and($this->unit->currentAssignment()->exists())->toBeFalse();
    expect($spare->fresh()->status)->toBe('assigned')->and($replacement->equipment_id)->toBe($spare->id);
    expect($broken->fresh()->returned_at)->not->toBeNull();
    $this->get(route('equipment.show', $this->unit))->assertOk()->assertSee('Keyboard failure');
    $this->get(route('equipment.show', $spare))->assertOk()->assertSee('Replacement spare')->assertSee('Fictional branch employee');
});
