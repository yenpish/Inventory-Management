<?php

use App\EquipmentAssignmentManager;
use App\Models\Equipment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())->toBe(':memory:');
    $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
    $this->actor = User::factory()->administrator()->create();
    $this->unit = Equipment::factory()->create();
    $this->assignment = app(EquipmentAssignmentManager::class)->assign($this->unit, 'Fictional Recipient', null, $this->actor);
    $this->confirmUrl = route('equipment.return.confirm', [$this->unit, $this->assignment]);
    $this->submitUrl = route('equipment.return', [$this->unit, $this->assignment]);
});

test('opening reloading and cancelling return confirmation do not change custody or history', function () {
    $this->actingAs($this->actor);
    $before = $this->assignment->fresh()->getAttributes();
    $this->get(route('equipment.show', $this->unit))->assertOk()->assertSee($this->confirmUrl, false)->assertSee('button-caution')->assertDontSee('action="'.$this->submitUrl.'"', false);
    $this->get($this->confirmUrl)->assertOk()->assertSee($this->unit->asset_tag)->assertSee($this->unit->item->name)->assertSee('Fictional Recipient')->assertSee($this->unit->location->name)->assertSee('This ends the assignment and makes the equipment Available.')->assertSee('Confirm return')->assertSee('name="_token"', false)->assertSee('href="'.route('equipment.show', $this->unit).'"', false)->assertDontSee('@endcan');
    $this->get(route('equipment.show', $this->unit))->assertOk();
    $this->get($this->confirmUrl)->assertOk();
    expect($this->assignment->fresh()->getAttributes())->toBe($before);
    expect($this->unit->fresh()->status)->toBe('assigned');
    $this->assertDatabaseCount('equipment_submissions', 0);
    $this->assertDatabaseCount('equipment_events', 0);
});

test('return requires explicit confirmation and a valid submission key', function () {
    $this->actingAs($this->actor);
    $this->from($this->confirmUrl)->post($this->submitUrl, ['submission_key' => (string) Str::uuid()])->assertSessionHasErrors(['return_confirmed' => 'Confirm the equipment return.']);
    $this->post($this->submitUrl, ['return_confirmed' => '1', 'submission_key' => 'invalid'])->assertSessionHasErrors('submission_key');
    expect($this->unit->fresh()->status)->toBe('assigned')->and($this->assignment->fresh()->returned_at)->toBeNull();
    $this->assertDatabaseCount('equipment_submissions', 0);
});

test('confirmed return preserves history and retries cannot end a subsequent assignment', function () {
    $this->actingAs($this->actor);
    $this->travelTo(now()->startOfSecond());
    $key = $this->get($this->confirmUrl)->assertOk()->viewData('submissionKey');
    $data = ['submission_key' => $key, 'return_confirmed' => '1'];
    $this->post($this->submitUrl, $data)->assertSessionHasNoErrors()->assertRedirectToRoute('equipment.show', $this->unit);
    expect($this->unit->fresh()->status)->toBe('available')->and($this->assignment->fresh()->returned_by)->toBe($this->actor->id)->and($this->assignment->fresh()->returned_at->equalTo(now()))->toBeTrue();
    $this->get(route('equipment.show', $this->unit))->assertOk()->assertSee('Returned')->assertSee('Fictional Recipient');
    $returned = $this->assignment->fresh()->getAttributes();
    $second = app(EquipmentAssignmentManager::class)->assign($this->unit, 'Fictional Second Recipient', null, $this->actor);
    $this->post($this->submitUrl, $data)->assertSessionHasNoErrors()->assertSessionHas('status', 'Already recorded. No equipment changed.');
    $this->post($this->submitUrl, [...$data, 'submission_key' => (string) Str::uuid()])->assertSessionHasErrors('equipment');
    $this->post(route('equipment.return', [$this->unit, $second]), $data)->assertSessionHasErrors('submission_key');
    expect($this->assignment->fresh()->getAttributes())->toBe($returned);
    expect($second->fresh()->returned_at)->toBeNull()->and($this->unit->fresh()->status)->toBe('assigned');
    $this->assertDatabaseCount('equipment_assignments', 2);
    $this->assertDatabaseCount('equipment_submissions', 1);
});

test('return confirmation rejects guests viewers unrelated equipment and stale assignments', function () {
    $this->get($this->confirmUrl)->assertRedirectToRoute('login');
    $this->actingAs(User::factory()->create())->get($this->confirmUrl)->assertForbidden();
    $this->post($this->submitUrl, ['submission_key' => (string) Str::uuid(), 'return_confirmed' => '1'])->assertForbidden();
    $this->actingAs($this->actor);
    $other = Equipment::factory()->create();
    $this->get(route('equipment.return.confirm', [$other, $this->assignment]))->assertNotFound();
    app(EquipmentAssignmentManager::class)->returnEquipment($this->unit, $this->assignment, $this->actor);
    $this->get($this->confirmUrl)->assertRedirectToRoute('equipment.show', $this->unit)->assertSessionHasErrors('equipment');
    $this->assertDatabaseCount('equipment_assignments', 1);
});

test('return confirmation escapes recipient details', function () {
    $other = Equipment::factory()->create();
    $assignment = app(EquipmentAssignmentManager::class)->assign($other, '<script>fictional()</script>', null, $this->actor);
    $this->actingAs($this->actor)->get(route('equipment.return.confirm', [$other, $assignment]))->assertOk()->assertSee('&lt;script&gt;fictional()&lt;/script&gt;', false)->assertDontSee('<script>fictional()</script>', false);
});

test('ordinary return is the final assigned equipment operation', function () {
    $page = $this->actingAs($this->actor)->get(route('equipment.show', $this->unit))->assertOk();
    $document = new DOMDocument;
    @$document->loadHTML($page->getContent());
    $xpath = new DOMXPath($document);
    $actions = $xpath->query('//main//a[normalize-space(.)="Transfer" or normalize-space(.)="Replace equipment" or normalize-space(.)="Return for repair" or normalize-space(.)="Return equipment"]');
    expect(array_map(fn (DOMNode $node): string => trim($node->textContent), iterator_to_array($actions)))->toBe(['Transfer', 'Replace equipment', 'Return for repair', 'Return equipment']);
});
