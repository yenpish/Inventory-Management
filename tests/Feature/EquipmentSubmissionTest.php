<?php

use App\EquipmentAssignmentManager;
use App\Models\Equipment;
use App\Models\EquipmentAssignment;
use App\Models\EquipmentSubmission;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())->toBe(':memory:');
    $this->artisan('migrate', ['--database' => 'sqlite', '--no-interaction' => true])->assertSuccessful();
    $this->actor = User::factory()->administrator()->create();
    $this->unit = Equipment::factory()->create();
    $this->actingAs($this->actor);
});

test('old assignment and return retries remain no ops after complete cycles and reassignment', function () {
    $data = ['submission_key' => (string) Str::uuid(), 'recipient_name' => 'Fictional One', 'recipient_department' => 'Demo'];
    $assign = route('equipment.assign', $this->unit);
    $this->post($assign, $data)->assertSessionHasNoErrors();
    $first = EquipmentAssignment::sole();
    $originalAssigned = $first->assigned_at->toDateTimeString();
    $this->post($assign, $data)->assertSessionHasNoErrors()->assertSessionHas('status', 'Already recorded. No equipment changed.');
    $return = route('equipment.return', [$this->unit, $first]);
    $returnData = ['submission_key' => (string) Str::uuid(), 'return_confirmed' => '1'];
    $this->post($return, $returnData)->assertSessionHasNoErrors();
    $originalReturned = $first->fresh()->returned_at->toDateTimeString();
    $this->post($return, $returnData)->assertSessionHasNoErrors()->assertSessionHas('status', 'Already recorded. No equipment changed.');
    $this->post($assign, $data)->assertSessionHasNoErrors()->assertSessionHas('status', 'Already recorded. No equipment changed.');
    expect($this->unit->fresh()->status)->toBe('available');
    $this->assertDatabaseCount('equipment_assignments', 1);
    $secondData = [...$data, 'submission_key' => (string) Str::uuid(), 'recipient_name' => 'Fictional Two'];
    $this->post($assign, $secondData)->assertSessionHasNoErrors();
    $second = $this->unit->currentAssignment()->sole();
    $this->post($assign, $data)->assertSessionHasNoErrors();
    $this->post($return, $returnData)->assertSessionHasNoErrors();
    expect($this->unit->fresh()->status)->toBe('assigned')->and($this->unit->currentAssignment()->sole()->id)->toBe($second->id);
    $this->post(route('equipment.return', [$this->unit, $second]), ['return_confirmed' => '1', 'submission_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
    $this->post($assign, $data)->assertSessionHasNoErrors();
    expect($this->unit->fresh()->status)->toBe('available');
    expect($first->fresh()->assigned_at->toDateTimeString())->toBe($originalAssigned)->and($first->fresh()->returned_at->toDateTimeString())->toBe($originalReturned);
    $this->assertDatabaseCount('equipment_assignments', 2);
    $this->assertDatabaseCount('equipment_submissions', 4);
});

test('a token cannot be reused for different recipient department equipment actor or action', function (string $change) {
    $key = (string) Str::uuid();
    $data = ['submission_key' => $key, 'recipient_name' => 'Demo Person', 'recipient_department' => 'Demo Office'];
    $this->post(route('equipment.assign', $this->unit), $data)->assertSessionHasNoErrors();
    $record = EquipmentAssignment::sole();
    $unit = $this->unit;
    if ($change === 'recipient') {
        $data['recipient_name'] = 'Different Demo';
    } elseif ($change === 'department') {
        $data['recipient_department'] = null;
    } elseif ($change === 'equipment') {
        $unit = Equipment::factory()->create();
    } elseif ($change === 'actor') {
        $this->actingAs(User::factory()->administrator()->create());
    }
    $url = $change === 'action' ? route('equipment.return', [$unit, $record]) : route('equipment.assign', $unit);
    $this->post($url, [...$data, 'return_confirmed' => '1'])->assertSessionHasErrors('submission_key');
    expect($this->unit->fresh()->status)->toBe('assigned')->and($record->fresh()->returned_at)->toBeNull();
    $this->assertDatabaseCount('equipment_assignments', 1);
    $this->assertDatabaseCount('equipment_submissions', 1);
})->with(['recipient', 'department', 'equipment', 'actor', 'action']);

test('a return token cannot close a later assignment or be reused to assign', function () {
    $manager = app(EquipmentAssignmentManager::class);
    $first = $manager->assign($this->unit, 'Demo One', null, $this->actor);
    $key = (string) Str::uuid();
    $this->post(route('equipment.return', [$this->unit, $first]), ['return_confirmed' => '1', 'submission_key' => $key])->assertSessionHasNoErrors();
    $second = $manager->assign($this->unit, 'Demo Two', null, $this->actor);
    $this->post(route('equipment.return', [$this->unit, $second]), ['return_confirmed' => '1', 'submission_key' => $key])->assertSessionHasErrors('submission_key');
    $this->post(route('equipment.assign', $this->unit), ['submission_key' => $key, 'recipient_name' => 'Demo One'])->assertSessionHasErrors('submission_key');
    expect($second->fresh()->returned_at)->toBeNull()->and($this->unit->fresh()->status)->toBe('assigned');
});

test('equipment HTTP actions require a valid submission token', function (mixed $key) {
    $payload = ['recipient_name' => 'Demo', 'submission_key' => $key];
    $this->post(route('equipment.assign', $this->unit), $payload)->assertSessionHasErrors('submission_key');
    $record = app(EquipmentAssignmentManager::class)->assign($this->unit, 'Demo', null, $this->actor);
    $this->post(route('equipment.return', [$this->unit, $record]), [...$payload, 'return_confirmed' => '1'])->assertSessionHasErrors('submission_key');
    expect($record->fresh()->returned_at)->toBeNull();
    $this->assertDatabaseCount('equipment_submissions', 0);
})->with([null, '', 'bad-token', ['not-a-string']]);

test('failed validation keeps recipient input and unused token can be retried', function () {
    $key = (string) Str::uuid();
    $url = route('equipment.show', $this->unit);
    $this->from($url)->post(route('equipment.assign', $this->unit), ['submission_key' => $key, 'recipient_department' => 'Demo Office'])->assertSessionHasErrors('recipient_name')->assertSessionHasInput('recipient_department', 'Demo Office');
    $this->assertDatabaseCount('equipment_submissions', 0);
    $this->post(route('equipment.assign', $this->unit), ['submission_key' => $key, 'recipient_name' => 'Corrected Demo', 'recipient_department' => 'Demo Office'])->assertSessionHasNoErrors();
    $this->assertDatabaseCount('equipment_submissions', 1);
});

test('fresh equipment forms use distinct tokens and do not reuse flashed tokens across actions', function () {
    $extract = function (): string {
        $assignment = $this->unit->currentAssignment()->first();
        $url = $assignment ? route('equipment.return.confirm', [$this->unit, $assignment]) : route('equipment.show', $this->unit);
        $html = $this->get($url)->assertOk()->getContent();
        $document = new DOMDocument;
        @$document->loadHTML($html);
        $token = (new DOMXPath($document))->query('//input[@name="submission_key"]')->item(0)->getAttribute('value');
        expect(Str::isUuid($token))->toBeTrue();

        return $token;
    };
    $first = $extract();
    expect($extract())->not->toBe($first);
    $this->post(route('equipment.assign', $this->unit), ['submission_key' => $first, 'recipient_name' => 'Demo Person'])->assertSessionHasNoErrors();
    $this->withSession(['_old_input' => ['submission_key' => $first]]);
    expect($extract())->not->toBe($first);
});

test('submission insertion failure rolls back status and history and allows retry', function (string $action) {
    $manager = app(EquipmentAssignmentManager::class);
    $record = $action === 'return' ? $manager->assign($this->unit, 'Demo Person', null, $this->actor) : null;
    $key = (string) Str::uuid();
    $run = fn () => $action === 'assign' ? $manager->assign($this->unit, 'Demo Person', null, $this->actor, $key) : $manager->returnEquipment($this->unit, $record, $this->actor, $key);
    EquipmentSubmission::creating(function (): never {
        throw new RuntimeException('Simulated submission failure');
    });
    try {
        expect($run)->toThrow(RuntimeException::class);
    } finally {
        EquipmentSubmission::flushEventListeners();
        EquipmentSubmission::clearBootedModels();
    }
    $this->assertDatabaseCount('equipment_submissions', 0);
    expect($this->unit->fresh()->status)->toBe($action === 'assign' ? 'available' : 'assigned');
    if ($record !== null) {
        expect($record->fresh()->returned_at)->toBeNull();
    } else {
        $this->assertDatabaseCount('equipment_assignments', 0);
    }
    $run();
    $this->assertDatabaseCount('equipment_submissions', 1);
})->with(['assign', 'return']);

test('token spelling is case insensitive and ledger records cannot be rewritten or deleted', function () {
    $manager = app(EquipmentAssignmentManager::class);
    $key = (string) Str::uuid();
    $first = $manager->assign($this->unit, 'Demo Person', null, $this->actor, strtoupper($key));
    $retry = $manager->assign($this->unit, 'Demo Person', null, $this->actor, $key);
    expect($retry->id)->toBe($first->id)->and($retry->submissionReplayed)->toBeTrue();
    $submission = EquipmentSubmission::sole();
    expect(fn () => $submission->delete())->toThrow(LogicException::class);
    $submission->action = 'return';
    expect(fn () => $submission->save())->toThrow(LogicException::class);
});

test('service calls reject malformed tokens without recording an action', function () {
    $manager = app(EquipmentAssignmentManager::class);
    expect(fn () => $manager->assign($this->unit, 'Demo Person', null, $this->actor, 'invalid'))->toThrow(ValidationException::class);
    $record = $manager->assign($this->unit, 'Demo Person', null, $this->actor);
    expect(fn () => $manager->returnEquipment($this->unit, $record, $this->actor, 'invalid'))->toThrow(ValidationException::class);
    expect($this->unit->fresh()->status)->toBe('assigned')->and($record->fresh()->returned_at)->toBeNull();
    $this->assertDatabaseCount('equipment_submissions', 0);
});
