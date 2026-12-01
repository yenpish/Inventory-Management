<?php

use App\DeletedRecordManager;
use App\Models\User;
use App\RecordBatchManager;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../vendor/autoload.php';
$database = $argv[1] ?? '';
if (getenv('INVENTORY_DELETE_VERIFY') !== '1' || getenv('DB_PORT') !== '3311' || ! preg_match('/\Ainventory_delete_verify_[a-f0-9]{24}\z/', $database)) {
    throw new RuntimeException('Disposable deletion verification is not enabled.');
}
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$source = [...config('database.connections.mysql'), 'host' => '127.0.0.1', 'port' => 3311, 'database' => $database, 'url' => null];
DB::purge();
config(['database.default' => 'mysql', 'database.connections' => ['mysql' => $source], 'local-maintenance.enabled' => false]);
$server = DB::selectOne('SELECT DATABASE() AS name, @@datadir AS directory, @@port AS port');
if ($server->name !== $database || (int) $server->port !== 3311 || ! preg_match('/inventory-cleanup-maria-[a-f0-9]{32}/', $server->directory)) {
    throw new RuntimeException('Wrong disposable server.');
}
$actor = User::findOrFail((int) ($argv[2] ?? 0));
$operations = app(RecordBatchManager::class);
$scope = $operations->open($actor, $argv[3] ?? '');
echo 'READY:'.DB::selectOne('SELECT CONNECTION_ID() AS id')->id."\n";
flush();
try {
    $result = $scope['purpose'] === 'deleted-records' ? app(DeletedRecordManager::class)->confirm($actor, $scope, $operations) : $operations->confirm($actor, $scope);
} catch (ValidationException $exception) {
    echo json_encode($exception->errors(), JSON_THROW_ON_ERROR);
    exit(2);
}
echo json_encode($result, JSON_THROW_ON_ERROR)."\n";
