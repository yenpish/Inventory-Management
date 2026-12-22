<?php

use App\EquipmentAssignmentManager;
use App\Models\Equipment;
use App\Models\EquipmentAssignment;
use App\Models\Item;
use App\Models\Location;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

uses(TestCase::class);

test('disposable MariaDB preserves HTTP workflows and serialises competing equipment actions', function () {
    if (getenv('M3_MARIADB_CONCURRENCY') !== '1') {
        $this->markTestSkipped('Explicit opt-in required to create a disposable equipment verification database.');
    }
    $database = 'm3_equipment_verify_'.bin2hex(random_bytes(12));
    $source = (require base_path('config/database.php'))['connections']['mysql'];
    unset($source['url']);
    $source['timezone'] = '+00:00';
    DB::purge();
    config(['database.default' => 'mysql', 'database.connections' => ['admin' => [...$source, 'database' => ''], 'mysql' => [...$source, 'database' => $database]], 'session.driver' => 'array', 'cache.default' => 'array']);
    $admin = DB::connection('admin');
    $created = false;
    $workers = [];
    try {
        if (! preg_match('/\Am3_equipment_verify_[a-f0-9]{24}\z/', $database) || $admin->selectOne('SELECT DATABASE() AS name')->name !== null) {
            throw new RuntimeException('Refusing unsafe database provisioning.');
        }
        $admin->statement('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $created = true;
        expect(DB::selectOne('SELECT DATABASE() AS name')->name)->toBe($database);
        $this->artisan('migrate', ['--database' => 'mysql', '--no-interaction' => true])->assertSuccessful();
        $actor = User::factory()->administrator()->create();
        $this->actingAs($actor);
        $pages = [];
        $item = Item::factory()->create(['tracking_type' => 'asset']);
        $location = Location::factory()->create();
        $registration = ['item_id' => $item->id, 'location_id' => $location->id, 'asset_tag' => 'FIC-CONCURRENCY-001', 'brand' => 'Fictional', 'model' => 'Demo', 'status' => 'available'];
        $pages['registration'] = $this->get(route('equipment.create'))->assertOk()->getContent();
        $this->post(route('equipment.store'), $registration)->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('equipment.store'), $registration)->assertSessionHasErrors('asset_tag');
        $unit = Equipment::sole();
        $pages['available'] = $this->get(route('equipment.show', $unit))->assertOk()->getContent();
        $this->post(route('equipment.assign', $unit), ['submission_key' => (string) Str::uuid(), 'recipient_name' => 'Fictional HTTP recipient'])->assertSessionHasNoErrors();
        $record = EquipmentAssignment::sole();
        $pages['assigned'] = $this->get(route('equipment.show', $unit))->assertOk()->assertSee('Fictional HTTP recipient')->assertDontSee('@endcan')->getContent();
        $returnKey = $this->get(route('equipment.return.confirm', [$unit, $record]))->assertOk()->viewData('submissionKey');
        $this->post(route('equipment.return', [$unit, $record]), ['submission_key' => $returnKey])->assertSessionHasErrors('return_confirmed');
        expect($unit->fresh()->status)->toBe('assigned')->and($record->fresh()->returned_at)->toBeNull();
        $this->post(route('equipment.return', [$unit, $record]), ['submission_key' => $returnKey, 'return_confirmed' => '1'])->assertSessionHasNoErrors();
        $this->post(route('equipment.return', [$unit, $record]), ['submission_key' => (string) Str::uuid(), 'return_confirmed' => '1'])->assertSessionHasErrors('equipment');
        expect($unit->fresh()->status)->toBe('available')->and($record->fresh()->returned_by)->toBe($actor->id);
        $pages['returned'] = $this->get(route('equipment.show', $unit))->assertOk()->getContent();
        $stock = Item::factory()->create(['tracking_type' => 'stock']);
        $payload = ['item_id' => $stock->id, 'location_id' => $location->id, 'quantity' => '10.5000', 'submission_key' => (string) Str::uuid()];
        $this->post(route('stock.store', 'receive'), $payload)->assertSessionHasNoErrors();
        $this->post(route('stock.store', 'receive'), $payload)->assertSessionHasNoErrors();
        $this->post(route('stock.store', 'issue'), [...$payload, 'quantity' => '2.2500', 'submission_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $this->post(route('stock.store', 'issue'), [...$payload, 'quantity' => '9', 'submission_key' => (string) Str::uuid()])->assertSessionHasErrors('quantity');
        expect(StockBalance::sole()->quantity)->toBe('8.2500')->and(StockMovement::count())->toBe(2);
        expect(StockMovement::orderBy('id')->pluck('quantity_change')->all())->toBe(['10.5000', '-2.2500']);
        $this->get(route('balances.index'))->assertOk()->assertSee('8.25');
        $this->get(route('movements.index'))->assertOk()->assertSee($stock->name);
        foreach (['stock-balances', 'movements', 'stock/receive', 'stock/issue', 'equipment'] as $path) {
            $pages[str_replace('/', '-', $path)] = $this->get('/'.$path)->assertOk()->getContent();
        }
        $viewer = User::factory()->create();
        $pages['viewer'] = $this->actingAs($viewer)->get(route('equipment.show', $unit))->assertOk()->assertDontSee('Assign equipment')->getContent();
        $this->post(route('equipment.assign', $unit), ['submission_key' => (string) Str::uuid(), 'recipient_name' => 'Fictional viewer'])->assertForbidden();
        $this->post(route('stock.store', 'receive'), $payload)->assertForbidden();

        $manager = app(EquipmentAssignmentManager::class);
        $parentId = (int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id;
        $contend = function (string $operation, callable $parentAction, int $expectedExit, bool $commit = true, ?EquipmentAssignment $assignment = null, ?string $token = null, ?Equipment $target = null) use ($database, $unit, $actor, $parentId, $admin, &$workers): string {
            DB::beginTransaction();
            $parentAction();
            $worker = new Process([PHP_BINARY, base_path('tests/MariaDbEquipmentWorker.php'), $database, (string) ($target ?? $unit)->id, (string) $actor->id, $operation, (string) $assignment?->id, $token ?? ''], base_path(), timeout: 20);
            $workers[] = $worker;
            $worker->start();
            $output = '';
            expect($worker->waitUntil(function (string $type, string $chunk) use (&$output): bool {
                $output .= $chunk;

                return preg_match('/READY:([0-9]+)/', $output) === 1;
            }))->toBeTrue();
            preg_match('/READY:([0-9]+)/', $output, $matches);
            $workerId = (int) $matches[1];
            expect($workerId)->not->toBe($parentId);
            $deadline = microtime(true) + 10;
            do {
                $waiting = (int) $admin->selectOne("SELECT COUNT(*) AS waiting FROM information_schema.INNODB_TRX WHERE trx_mysql_thread_id = ? AND trx_state = 'LOCK WAIT'", [$workerId])->waiting === 1;
                if (! $waiting) {
                    usleep(250000);
                }
            } while (! $waiting && microtime(true) < $deadline);
            if (! $waiting) {
                $process = $admin->select('SELECT ID, STATE, INFO FROM information_schema.PROCESSLIST WHERE ID = ?', [$workerId]);
                $transactions = $admin->select('SELECT trx_id, trx_state, trx_mysql_thread_id, trx_query FROM information_schema.INNODB_TRX WHERE trx_mysql_thread_id IN (?, ?)', [$parentId, $workerId]);
                $engines = $admin->select("SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME IN ('equipment', 'equipment_assignments', 'equipment_submissions')", [$database]);
                throw new RuntimeException('No lock wait observed for '.$operation.'. Worker output: '.$worker->getOutput().' '.$worker->getErrorOutput().' Diagnostics: '.json_encode(compact('process', 'transactions', 'engines'), JSON_THROW_ON_ERROR));
            }
            if ($commit) {
                DB::commit();
            } else {
                DB::rollBack();
            }
            expect($worker->wait())->toBe($expectedExit);

            return $worker->getOutput();
        };
        $output = $contend('assign', fn () => $manager->assign($unit, 'Fictional winning recipient', null, $actor), 2);
        expect($output)->toContain('"status":"rejected"');
        expect($unit->fresh()->status)->toBe('assigned')->and($unit->assignments()->whereNull('returned_at')->count())->toBe(1);
        $active = $unit->currentAssignment()->sole();
        expect($active->recipient_name)->toBe('Fictional winning recipient');
        $output = $contend('return', fn () => $manager->returnEquipment($unit, $active, $actor), 2, assignment: $active);
        expect($output)->toContain('"status":"rejected"');
        expect($unit->fresh()->status)->toBe('available')->and($active->fresh()->returned_by)->toBe($actor->id);
        $before = EquipmentAssignment::count();
        $output = $contend('assign', fn () => $manager->assign($unit, 'Fictional rolled-back recipient', null, $actor), 0, commit: false);
        expect($output)->toContain('"status":"recorded"');
        expect(EquipmentAssignment::count())->toBe($before + 1);
        expect($unit->fresh()->status)->toBe('assigned')->and($unit->currentAssignment()->sole()->recipient_name)->toBe('Fictional competing recipient');
        expect(EquipmentAssignment::where('recipient_name', 'Fictional rolled-back recipient')->exists())->toBeFalse();
        $manager->returnEquipment($unit, $unit->currentAssignment()->sole(), $actor);
        $token = (string) Str::uuid();
        $output = $contend('assign', fn () => $manager->assign($unit, 'Fictional competing recipient', null, $actor, $token), 0, token: $token);
        expect($output)->toContain('"replayed":true');
        $active = $unit->currentAssignment()->sole();
        $returnToken = (string) Str::uuid();
        $output = $contend('return', fn () => $manager->returnEquipment($unit, $active, $actor, $returnToken), 0, assignment: $active, token: $returnToken);
        expect($output)->toContain('"replayed":true');
        expect($unit->fresh()->status)->toBe('available');
        $other = Equipment::factory()->create();
        $collisionToken = (string) Str::uuid();
        $output = $contend('assign', fn () => $manager->assign($unit, 'Fictional token winner', null, $actor, $collisionToken), 2, token: $collisionToken, target: $other);
        expect($output)->toContain('submission_key');
        expect($other->fresh()->status)->toBe('available')->and($other->assignments()->count())->toBe(0);
        expect(StockBalance::sole()->quantity)->toBe('8.2500')->and(StockMovement::count())->toBe(2);
        if (getenv('INVENTORY_REVIEW_RENDER') === '1') {
            $manager->returnEquipment($unit, $unit->currentAssignment()->sole(), $actor);
            $manager->assign($unit, str_repeat('R', 255), null, $actor);
            $unit->update(['asset_tag' => str_repeat('A', 255), 'brand' => str_repeat('B', 255), 'model' => str_repeat('M', 255)]);
            $pages['long-details'] = $this->actingAs($actor)->get(route('equipment.show', $unit))->assertOk()->getContent();
            file_put_contents(sys_get_temp_dir().DIRECTORY_SEPARATOR.'equipment-workflow-review.json', json_encode($pages, JSON_THROW_ON_ERROR));
        }
    } finally {
        foreach ($workers as $worker) {
            if ($worker->isRunning()) {
                $worker->stop();
            }
        }
        if (DB::connection('mysql')->transactionLevel() > 0) {
            DB::connection('mysql')->rollBack(0);
        }
        DB::purge('mysql');
        if ($created && preg_match('/\Am3_equipment_verify_[a-f0-9]{24}\z/', $database)) {
            $admin->statement('DROP DATABASE `'.$database.'`');
        }
        DB::purge('admin');
    }
})->group('mariadb');
