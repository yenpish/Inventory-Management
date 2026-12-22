<?php

use App\EquipmentLifecycleManager;
use App\Models\Equipment;
use App\Models\EquipmentAssignment;
use App\Models\Item;
use App\Models\Location;
use App\Models\StockCount;
use App\Models\User;
use App\StockManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

uses(TestCase::class);
test('disposable MariaDB supports supervisor workflows and conflicting stock and equipment actions', function () {
    if (getenv('INVENTORY_WORKFLOW_MARIADB') !== '1') {
        $this->markTestSkipped('Opt in to disposable workflow verification.');
    }
    $database = 'inventory_workflow_verify_'.bin2hex(random_bytes(12));
    $source = (require base_path('config/database.php'))['connections']['mysql'];
    unset($source['url']);
    $source['timezone'] = '+00:00';
    DB::purge();
    config(['database.default' => 'mysql', 'database.connections' => ['admin' => [...$source, 'database' => ''], 'mysql' => [...$source, 'database' => $database]], 'session.driver' => 'array', 'cache.default' => 'array']);
    $admin = DB::connection('admin');
    $created = false;
    $workers = [];
    try {
        if (! preg_match('/\Ainventory_workflow_verify_[a-f0-9]{24}\z/', $database) || $admin->selectOne('SELECT DATABASE() AS name')->name !== null) {
            throw new RuntimeException('Unsafe provisioning.');
        }
        $admin->statement('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $created = true;
        expect(DB::selectOne('SELECT DATABASE() AS name')->name)->toBe($database);
        expect(DB::selectOne('SELECT @@session.time_zone AS timezone')->timezone)->toBe('+00:00');
        $this->artisan('migrate', ['--database' => 'mysql', '--no-interaction' => true])->assertSuccessful();
        $actor = User::factory()->administrator()->create(['name' => 'Fictional Administrator']);
        $this->actingAs($actor);
        $storage = Location::factory()->create(['name' => 'Fictional headquarters']);
        $branch = Location::factory()->create(['name' => 'Fictional branch']);
        $repair = Location::factory()->create(['name' => 'Fictional repair room']);
        $stock = Item::factory()->create(['tracking_type' => 'stock']);
        $stockManager = app(StockManager::class);
        $stockManager->receive($stock, $storage, '10.5000', $actor);
        $countData = ['item_id' => $stock->id, 'location_id' => $storage->id, 'counted_quantity' => '8.2500', 'minimum_quantity' => '9', 'reason' => 'Fictional cupboard count', 'submission_key' => (string) Str::uuid()];
        $pages = [];
        $pages['count-form'] = $this->get(route('counts.create', ['item' => $stock->id, 'location' => $storage->id]))->assertOk()->getContent();
        $pages['count-preview'] = $this->post(route('counts.preview'), $countData)->assertOk()->assertSee('-2.25')->getContent();
        $this->post(route('counts.store'), [...$countData, 'expected_quantity' => '10.5000'])->assertSessionHasNoErrors();
        $pages['count-repeat'] = $this->get(route('counts.create', ['item' => $stock->id, 'location' => $storage->id]))->assertOk()->assertSee('value="9"', false)->getContent();
        $this->post(route('counts.store'), [...$countData, 'expected_quantity' => '10.5000'])->assertSessionHasNoErrors()->assertSessionHas('status', 'Already recorded. No stock changed.');
        expect(StockCount::sole()->movement->quantity_change)->toBe('-2.2500');
        $transferData = ['item_id' => $stock->id, 'from_location_id' => $storage->id, 'to_location_id' => $branch->id, 'quantity' => '2.25', 'reason' => 'Replenish branch', 'submission_key' => (string) Str::uuid()];
        $pages['stock-transfer'] = $this->get(route('transfers.create'))->assertOk()->getContent();
        $this->post(route('transfers.store'), $transferData)->assertSessionHasNoErrors();
        expect($stock->stockBalances()->where('location_id', $storage->id)->sole()->quantity)->toBe('6.0000');
        expect($stock->stockBalances()->where('location_id', $branch->id)->sole()->quantity)->toBe('2.2500');
        $asset = Item::factory()->create(['tracking_type' => 'asset', 'name' => 'Fictional office laptop']);
        $this->post(route('equipment.store'), ['item_id' => $asset->id, 'asset_tag' => 'DEMO-LAPTOP-001', 'brand' => 'Fictional', 'model' => 'Demo Laptop', 'location_id' => $storage->id, 'status' => 'available'])->assertSessionHasNoErrors();
        $unit = Equipment::sole();
        $action = function (string $operation, ?Location $destination, string $reason) use ($unit): void {
            $this->post(route('equipment.actions.store', [$unit, $operation]), ['location_id' => $destination?->id, 'reason' => $reason, 'submission_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        };
        $action('transfer', $branch, 'Branch deployment');
        $this->post(route('equipment.assign', $unit), ['recipient_name' => 'Fictional branch recipient', 'submission_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $record = EquipmentAssignment::sole();
        $this->post(route('equipment.actions.store', [$unit, 'repair']), ['reason' => 'Screen failure', 'submission_key' => (string) Str::uuid()])->assertSessionHasErrors('equipment');
        $returnKey = $this->get(route('equipment.return.confirm', [$unit, $record]))->assertOk()->viewData('submissionKey');
        $this->post(route('equipment.return', [$unit, $record]), ['submission_key' => $returnKey, 'return_confirmed' => '1'])->assertSessionHasNoErrors();
        $pages['send-repair'] = $this->get(route('equipment.actions.create', [$unit, 'repair']))->assertOk()->getContent();
        $action('repair', $repair, 'Screen failure');
        $pages['maintenance'] = $this->get(route('equipment.show', $unit))->assertOk()->getContent();
        $pages['complete-repair'] = $this->get(route('equipment.actions.create', [$unit, 'complete-repair']))->assertOk()->getContent();
        $action('complete-repair', $storage, 'Screen replaced and tested');
        expect($unit->fresh()->status)->toBe('available')->and($unit->fresh()->location_id)->toBe($storage->id);
        $pages['equipment-history'] = $this->get(route('equipment.show', $unit))->assertOk()->assertSee('Screen replaced and tested')->assertSee('Fictional branch recipient')->getContent();
        $pages['retire'] = $this->get(route('equipment.actions.create', [$unit, 'retire']))->assertOk()->getContent();
        $retirementUnit = Equipment::factory()->create(['item_id' => $asset->id, 'location_id' => $storage->id]);
        $this->post(route('equipment.actions.store', [$retirementUnit, 'retire']), ['reason' => 'Fictional obsolete unit', 'submission_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $pages['retired'] = $this->get(route('equipment.show', $retirementUnit))->assertOk()->assertSee('Record disposal')->getContent();
        $pages['disposal'] = $this->get(route('equipment.actions.create', [$retirementUnit, 'dispose']))->assertOk()->getContent();
        $this->post(route('equipment.actions.store', [$retirementUnit, 'dispose']), ['reason' => 'Fictional disposal outcome', 'submission_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $pages['disposed'] = $this->get(route('equipment.show', $retirementUnit))->assertOk()->assertSee('Disposed')->assertDontSee('Record disposal')->getContent();
        $pages['counts'] = $this->get(route('counts.index'))->assertOk()->getContent();
        $pages['balances'] = $this->get(route('balances.index', ['balance' => 'low']))->assertOk()->getContent();
        $pages['movements'] = $this->get(route('movements.index'))->assertOk()->assertSee('Transfer #')->getContent();
        $this->actingAs(User::factory()->create(['name' => 'Fictional Viewer']));
        $pages['viewer-history'] = $this->get(route('equipment.show', $unit))->assertOk()->assertDontSee('Send for repair')->getContent();
        $this->post(route('equipment.actions.store', [$unit, 'retire']), [])->assertForbidden();
        $this->post(route('counts.store'), [])->assertForbidden();
        $this->post(route('transfers.store'), [])->assertForbidden();
        $this->actingAs($actor);
        $parentId = (int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id;
        $contend = function (string $operation, int $entityId, callable $parentAction, int $exit) use ($database, $actor, $storage, $branch, $admin, $parentId, &$workers): string {
            DB::beginTransaction();
            $parentAction();
            $worker = new Process([PHP_BINARY, base_path('tests/InventoryWorkflowWorker.php'), $database, $operation, (string) $entityId, (string) $actor->id, (string) $storage->id, (string) $branch->id, (string) Str::uuid()], base_path(), timeout: 30);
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
                throw new RuntimeException('No lock wait observed: '.$worker->getOutput().' '.$worker->getErrorOutput());
            }
            DB::commit();
            expect($worker->wait())->toBe($exit);

            return $worker->getOutput();
        };
        $lifecycle = app(EquipmentLifecycleManager::class);
        $output = $contend('assign', $unit->id, fn () => $lifecycle->record($unit, 'repair', $repair, 'Concurrent failure', $actor, (string) Str::uuid()), 2);
        expect($output)->toContain('rejected');
        expect($unit->fresh()->status)->toBe('maintenance')->and($unit->currentAssignment()->exists())->toBeFalse();
        $lifecycle->record($unit, 'complete-repair', $storage, 'Concurrent test repair complete', $actor, (string) Str::uuid());
        $output = $contend('repair', $unit->id, fn () => $lifecycle->record($unit, 'transfer', $branch, 'Concurrent physical move', $actor, (string) Str::uuid()), 0);
        expect($output)->toContain('recorded');
        expect($unit->fresh()->status)->toBe('maintenance')->and($unit->fresh()->location_id)->toBe($branch->id);
        expect($unit->events()->latest('id')->first()->from_location_id)->toBe($branch->id);
        $concurrent = Item::factory()->create(['tracking_type' => 'stock']);
        $stockManager->receive($concurrent, $storage, '5');
        $output = $contend('count', $concurrent->id, fn () => $stockManager->count($concurrent, $storage, '4', '5', null, 'First count', $actor, (string) Str::uuid()), 2);
        expect($output)->toContain('Recorded stock changed');
        expect($concurrent->stockBalances()->sole()->quantity)->toBe('4.0000');
        $stockManager->receive($concurrent, $storage, '1');
        $output = $contend('transfer', $concurrent->id, fn () => $stockManager->transfer($concurrent, $storage, $branch, '3', 'First transfer', null, $actor, (string) Str::uuid()), 2);
        expect($output)->toContain('Insufficient stock');
        expect($concurrent->stockBalances()->where('location_id', $storage->id)->sole()->quantity)->toBe('2.0000');
        expect($concurrent->stockBalances()->where('location_id', $branch->id)->sole()->quantity)->toBe('3.0000');
        foreach (['stock_counts', 'stock_transfers', 'equipment_events'] as $table) {
            $column = DB::selectOne('SELECT DATA_TYPE, EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$database, $table, 'occurred_at']);
            expect($column->DATA_TYPE)->toBe('datetime')->and(strtolower($column->EXTRA))->not->toContain('on update');
        }
        if (getenv('INVENTORY_REVIEW_RENDER') === '1') {
            file_put_contents(sys_get_temp_dir().DIRECTORY_SEPARATOR.'supervisor-workflow-review.json', json_encode($pages, JSON_THROW_ON_ERROR));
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
        if ($created && preg_match('/\Ainventory_workflow_verify_[a-f0-9]{24}\z/', $database)) {
            $admin->statement('DROP DATABASE `'.$database.'`');
        }
        DB::purge('admin');
    }
})->group('mariadb');
