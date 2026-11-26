<?php

use App\Models\Equipment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())->toBe(':memory:');
    $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
});

test('authenticated users can print an individual escaped identity label without stock or custody changes', function () {
    $unit = Equipment::factory()->create(['asset_tag' => 'DEMO-NO-SERIAL', 'serial_number' => null, 'brand' => '<script>not code</script>', 'model' => 'Fictional model']);
    $this->get(route('labels.show', $unit))->assertRedirectToRoute('login');
    $this->actingAs(User::factory()->create())->get(route('labels.show', $unit))->assertOk()->assertSee('Print labels')->assertSee('DEMO-NO-SERIAL')->assertSee($unit->item->name)->assertSee('&lt;script&gt;', false)->assertDontSee('Serial:')->assertDontSee('<script>not code</script>', false);
    expect($unit->fresh()->status)->toBe('available');
    $this->assertDatabaseCount('equipment_events', 0);
    $this->assertDatabaseCount('equipment_assignments', 0);
});

test('selected label sheets include only selected equipment and optional serials including archived records', function () {
    $units = Equipment::factory()->count(3)->create();
    $units[0]->delete();
    $units[1]->update(['serial_number' => 'FIC-LABEL-001']);
    $this->actingAs(User::factory()->administrator()->create());
    $this->post(route('record-batches.preview'), ['kind' => 'equipment', 'action' => 'labels', 'ids' => [$units[0]->id, $units[1]->id]])->assertRedirectToRoute('labels.index', ['ids' => [$units[0]->id, $units[1]->id]]);
    $this->get(route('labels.index', ['ids' => [$units[0]->id, $units[1]->id]]))->assertOk()->assertSee($units[0]->asset_tag)->assertSee($units[1]->asset_tag)->assertDontSee($units[2]->asset_tag)->assertSee('Serial: FIC-LABEL-001')->assertViewHas('units', fn ($rows) => $rows->count() === 2);
    $this->get(route('labels.index', ['ids' => [999999]]))->assertSessionHasErrors('ids.0');
    $this->get(route('labels.index', ['ids' => [$units[0]->id, $units[0]->id]]))->assertSessionHasErrors('ids.0');
    $this->assertDatabaseCount('record_operations', 0);
});
