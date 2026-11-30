<?php

use App\InventoryPurger;
use App\LocalMaintenance;
use App\Models\User;
use App\RecordBatchManager;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../vendor/autoload.php';
if (getenv('INVENTORY_LOCAL_CLEANUP_VERIFY') !== '1' || getenv('DB_PORT') !== '3311') {
    throw new RuntimeException('Disposable local cleanup verification is not enabled.');
}
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$app->detectEnvironment(fn () => 'local');
$source = config('database.connections.mysql');
$source = [...$source, 'host' => '127.0.0.1', 'port' => 3311, 'database' => 'inventory_management', 'url' => null];
DB::purge();
config(['database.default' => 'mysql', 'database.connections' => ['mysql' => $source], 'local-maintenance.enabled' => true]);
$server = DB::selectOne('SELECT @@datadir AS directory, @@port AS port');
if ((int) $server->port !== 3311 || ! preg_match('/inventory-cleanup-maria-[a-f0-9]{32}/', $server->directory)) {
    throw new RuntimeException('Wrong disposable server.');
}
$actor = User::findOrFail((int) ($argv[1] ?? 0));
$operations = app(RecordBatchManager::class);
$scope = $operations->open($actor, $argv[2] ?? '');
echo 'READY:'.DB::selectOne('SELECT CONNECTION_ID() AS id')->id."\n";
flush();
try {
    $result = app(InventoryPurger::class)->perform($actor, $scope, $operations, app(LocalMaintenance::class));
} catch (ValidationException $exception) {
    echo json_encode($exception->errors(), JSON_THROW_ON_ERROR);
    exit(2);
}
echo json_encode($result, JSON_THROW_ON_ERROR)."\n";
