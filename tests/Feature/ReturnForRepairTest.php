<?php

use App\EquipmentAssignmentManager;
use App\EquipmentLifecycleManager;
use App\Models\Equipment;
use App\Models\Location;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())->toBe(':memory:');
    $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
    $this->admin = User::factory()->administrator()->create();
    $this->actingAs($this->admin);
    $this->unit = Equipment::factory()->create();
    $this->assignment = app(EquipmentAssignmentManager::class)->assign($this->unit, 'Fictional Amina', 'Demo', $this->admin);
});

function repairForm($test): array
{
    $page = $test->get(route('equipment.actions.create', [$test->unit, 'return-repair']))->assertOk()->assertSee('Fictional Amina');

    return ['token' => $page->viewData('token'), 'submission_key' => $page->viewData('submissionKey'), 'reason' => 'Fictional keyboard fault'];
}

test('opening refreshing cancelling and invalid input leave the current assignment unchanged', function () {
    $data = repairForm($this);
    repairForm($this);
    $this->get(route('equipment.show', $this->unit))->assertOk()->assertSee('Assigned');
    $this->post(route('equipment.actions.store', [$this->unit, 'return-repair']), [...$data, 'reason' => ''])->assertSessionHasErrors('reason');
    expect($this->unit->fresh()->status)->toBe('assigned')->and($this->assignment->fresh()->returned_at)->toBeNull();
    $this->assertDatabaseCount('equipment_events', 0);
    $this->assertDatabaseCount('record_operations', 0);
});

test('final submission returns and repairs once with the original recipient and optional destination', function () {
    $data = [...repairForm($this), 'location_id' => Location::factory()->create()->id];
    $url = route('equipment.actions.store', [$this->unit, 'return-repair']);
    $this->post($url, $data)->assertSessionHasNoErrors()->assertRedirectToRoute('equipment.show', $this->unit);
    expect($this->unit->fresh()->status)->toBe('maintenance')->and($this->unit->fresh()->location_id)->toBe($data['location_id']);
    expect($this->assignment->fresh()->returned_by)->toBe($this->admin->id)->and($this->assignment->fresh()->recipient_name)->toBe('Fictional Amina')->and($this->assignment->fresh()->active_equipment_id)->toBeNull();
    $event = $this->unit->events()->sole();
    expect($event->action)->toBe('repair')->and($event->user_id)->toBe($this->admin->id)->and($event->to_location_id)->toBe($data['location_id']);
    $this->post($url, $data)->assertSessionHasNoErrors()->assertSessionHas('status', 'Already recorded. No equipment changed.');
    $this->post($url, [...$data, 'reason' => 'Different fault'])->assertSessionHasErrors('operation');
    app(EquipmentLifecycleManager::class)->record($this->unit->fresh(), 'complete-repair', null, 'Fixed', $this->admin, (string) Str::uuid());
    $later = app(EquipmentAssignmentManager::class)->assign($this->unit->fresh(), 'Fictional Tan', null, $this->admin);
    $this->post($url, $data)->assertSessionHasNoErrors()->assertSessionHas('status', 'Already recorded. No equipment changed.');
    expect($later->fresh()->returned_at)->toBeNull()->and($this->unit->fresh()->status)->toBe('assigned');
    $this->assertDatabaseCount('equipment_events', 2);
    $this->assertDatabaseCount('record_operations', 1);
    $this->get(route('equipment.show', $this->unit))->assertOk()->assertSee('Returned')->assertSee('Sent for repair')->assertSee('Fictional Amina');
});

test('an unavailable destination rolls back the nested return and all submission records', function () {
    $data = [...repairForm($this), 'location_id' => Location::factory()->create(['is_active' => false])->id];
    $this->post(route('equipment.actions.store', [$this->unit, 'return-repair']), $data)->assertSessionHasErrors('location_id');
    expect($this->unit->fresh()->status)->toBe('assigned')->and($this->assignment->fresh()->returned_at)->toBeNull();
    $this->assertDatabaseCount('equipment_events', 0);
    $this->assertDatabaseCount('equipment_submissions', 0);
    $this->assertDatabaseCount('record_operations', 0);
});

test('a stale assignment cannot return a later recipient after a complete cycle', function () {
    $data = repairForm($this);
    $manager = app(EquipmentAssignmentManager::class);
    $manager->returnEquipment($this->unit, $this->assignment, $this->admin);
    $new = $manager->assign($this->unit->fresh(), 'Fictional Tan', null, $this->admin);
    $this->post(route('equipment.actions.store', [$this->unit, 'return-repair']), $data)->assertSessionHasErrors('equipment');
    expect($new->fresh()->returned_at)->toBeNull()->and($this->unit->fresh()->status)->toBe('assigned');
    $this->assertDatabaseCount('equipment_events', 0);
});

test('changed equipment and forged expired or cross-account confirmations are rejected', function () {
    $data = repairForm($this);
    $this->unit->update(['brand' => 'Changed']);
    $url = route('equipment.actions.store', [$this->unit, 'return-repair']);
    $this->post($url, $data)->assertSessionHasErrors('equipment');
    $this->post($url, [...$data, 'token' => 'forged'])->assertSessionHasErrors('operation');
    $this->actingAs(User::factory()->administrator()->create())->post($url, $data)->assertSessionHasErrors('operation');
    $this->actingAs($this->admin);
    $this->travel(31)->minutes();
    $this->post($url, $data)->assertSessionHasErrors('operation');
    expect($this->assignment->fresh()->returned_at)->toBeNull();
});

test('viewers cannot open or execute return for repair', function () {
    $data = repairForm($this);
    $this->actingAs(User::factory()->create());
    $this->get(route('equipment.actions.create', [$this->unit, 'return-repair']))->assertForbidden();
    $this->post(route('equipment.actions.store', [$this->unit, 'return-repair']), $data)->assertForbidden();
    expect($this->assignment->fresh()->returned_at)->toBeNull();
});
