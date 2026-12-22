<?php

use App\Models\Item;
use App\Models\Location;
use App\Models\StockMovement;
use App\Models\User;
use App\StockManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

uses(TestCase::class);

test('disposable MariaDB verifies atomic multi item issues decimal boundaries and a competing transfer', function () {
    if (getenv('INVENTORY_ISSUE_MARIADB') !== '1') {
        $this->markTestSkipped('Opt in to disposable multiple issue MariaDB verification.');
    }
    $database = 'inventory_workflow_verify_'.bin2hex(random_bytes(12));
    $source = (require base_path('config/database.php'))['connections']['mysql'];
    unset($source['url']);
    $source['timezone'] = '+00:00';
    DB::purge();
    config(['database.default' => 'mysql', 'database.connections' => ['admin' => [...$source, 'database' => ''], 'mysql' => [...$source, 'database' => $database]], 'session.driver' => 'array', 'cache.default' => 'array']);
    $admin = DB::connection('admin');
    $created = false;
    $worker = null;
    try {
        if (! preg_match('/\Ainventory_workflow_verify_[a-f0-9]{24}\z/', $database) || $admin->selectOne('SELECT DATABASE() AS name')->name !== null) {
            throw new RuntimeException('Unsafe test provisioning.');
        }
        $admin->statement('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $created = true;
        expect(DB::selectOne('SELECT DATABASE() AS name')->name)->toBe($database);
        $this->artisan('migrate', ['--database' => 'mysql', '--no-interaction' => true])->assertSuccessful();
        $actor = User::factory()->administrator()->create();
        $this->actingAs($actor);
        $office = Location::factory()->create();
        $branch = Location::factory()->create();
        $paper = Item::factory()->create(['tracking_type' => 'stock']);
        $toner = Item::factory()->create(['tracking_type' => 'stock']);
        $stock = app(StockManager::class);
        $stock->receive($paper, $office, '5.5', $actor);
        $stock->receive($toner, $office, '4.1234', $actor);
        $data = ['submission_key' => (string) Str::uuid(), 'location_id' => $office->id, 'rows' => [['item_id' => $paper->id, 'quantity' => '3.25'], ['item_id' => $toner->id, 'quantity' => '0.1234']]];
        $token = $this->post(route('issue-batches.preview'), $data)->assertOk()->viewData('token');
        DB::beginTransaction();
        $this->post(route('issue-batches.store'), ['token' => $token])->assertSessionHasNoErrors();
        $parentId = (int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id;
        $worker = new Process([PHP_BINARY, base_path('tests/InventoryWorkflowWorker.php'), $database, 'transfer', (string) $paper->id, (string) $actor->id, (string) $office->id, (string) $branch->id, (string) Str::uuid()], base_path(), timeout: 30);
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
        expect($waiting)->toBeTrue();
        DB::commit();
        expect($worker->wait())->toBe(2)->and($worker->getOutput())->toContain('Insufficient stock');
        expect($paper->stockBalances()->sole()->quantity)->toBe('2.2500')->and($toner->stockBalances()->sole()->quantity)->toBe('4.0000');
        $this->assertDatabaseCount('stock_movements', 4);
        $this->assertDatabaseCount('record_operations', 1);
        $this->post(route('issue-batches.store'), ['token' => $token])->assertSessionHas('status', 'Already issued. No stock changed.');
        $maximum = Item::factory()->create(['tracking_type' => 'stock']);
        $stock->receive($maximum, $office, '99999999999999.9999', $actor);
        $boundary = [...$data, 'submission_key' => (string) Str::uuid(), 'rows' => [['item_id' => $maximum->id, 'quantity' => '0.0001'], ['item_id' => $toner->id, 'quantity' => '4']]];
        $review = $this->post(route('issue-batches.preview'), $boundary)->assertOk();
        expect($review->viewData('scope')['rows'][0]['quantity_after'])->toBe('99999999999999.9998');
        $this->post(route('issue-batches.store'), ['token' => $review->viewData('token')])->assertSessionHasNoErrors();
        expect($maximum->stockBalances()->sole()->quantity)->toBe('99999999999999.9998')->and($toner->stockBalances()->sole()->quantity)->toBe('0.0000');
        $stale = $this->post(route('issue-batches.preview'), [...$data, 'submission_key' => (string) Str::uuid(), 'rows' => [['item_id' => $paper->id, 'quantity' => '1'], ['item_id' => $maximum->id, 'quantity' => '1']]])->assertOk()->viewData('token');
        $stock->issue($paper, $office, '2', $actor);
        $before = StockMovement::count();
        $this->post(route('issue-batches.store'), ['token' => $stale])->assertUnprocessable();
        expect($maximum->stockBalances()->sole()->quantity)->toBe('99999999999999.9998');
        $this->assertDatabaseCount('stock_movements', $before);
        $this->assertDatabaseCount('record_operations', 2);
    } finally {
        if ($worker !== null && $worker->isRunning()) {
            $worker->stop();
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
