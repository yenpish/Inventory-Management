<?php

use App\DemoWorkspace;
use App\Models\User;
use App\RecordBatchManager;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
if (getenv('INVENTORY_DEMO_CLEANUP_VERIFY') !== '1' || getenv('DB_PORT') !== '3311') {
    throw new RuntimeException('Disposable cleanup verification is not enabled.');
}
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$app->detectEnvironment(fn () => 'local');
$source = config('database.connections.demo');
$source['port'] = 3311;
$source['host'] = '127.0.0.1';
DB::purge();
config(['database.default' => 'demo', 'database.connections' => ['demo' => $source]]);
$server = DB::selectOne('SELECT @@datadir AS directory, @@port AS port');
if ((int) $server->port !== 3311 || ! preg_match('/inventory-cleanup-maria-[a-f0-9]{32}/', $server->directory)) {
    throw new RuntimeException('Wrong disposable server.');
}
$actor = User::findOrFail((int) ($argv[1] ?? 0));
$operations = app(RecordBatchManager::class);
$scope = $operations->open($actor, $argv[2] ?? '');
echo 'READY:'.DB::selectOne('SELECT CONNECTION_ID() AS id')->id."\n";
flush();
$result = app(DemoWorkspace::class)->perform($actor, $scope, $operations);
echo json_encode($result, JSON_THROW_ON_ERROR)."\n";
