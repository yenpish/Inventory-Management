<?php

use App\EquipmentAssignmentManager;
use App\EquipmentLifecycleManager;
use App\Models\Equipment;
use App\Models\Item;
use App\Models\Location;
use App\Models\User;
use App\StockManager;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../vendor/autoload.php';
[$script, $database, $operation, $id, $actorId, $fromId, $toId, $token] = $argv + array_fill(0, 8, '');
if (! preg_match('/\Ainventory_workflow_verify_[a-f0-9]{24}\z/', $database) || ! in_array($operation, ['count', 'transfer', 'assign', 'repair'], true) || ! ctype_digit($id) || ! ctype_digit($actorId) || ! ctype_digit($fromId) || ! ctype_digit($toId) || ! Str::isUuid($token)) {
    throw new RuntimeException('Unsafe workflow verification target.');
}
foreach (['DB_CONNECTION' => 'mysql', 'DB_DATABASE' => $database, 'DB_URL' => '', 'APP_CONFIG_CACHE' => __DIR__.'/../bootstrap/cache/'.$database.'.php'] as $key => $value) {
    putenv($key.'='.$value);
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
}
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$config = config('database.connections.mysql');
unset($config['url']);
$config['database'] = $database;
$config['timezone'] = '+00:00';
DB::purge();
config(['database.default' => 'mysql', 'database.connections' => ['mysql' => $config]]);
if (DB::selectOne('SELECT DATABASE() AS name')->name !== $database) {
    throw new RuntimeException('Wrong worker database.');
}
$actor = User::findOrFail((int) $actorId);
$entity = in_array($operation, ['assign', 'repair'], true) ? Equipment::findOrFail((int) $id) : Item::findOrFail((int) $id);
$from = Location::findOrFail((int) $fromId);
$to = Location::findOrFail((int) $toId);
echo 'READY:'.DB::selectOne('SELECT CONNECTION_ID() AS id')->id."\n";
flush();
try {
    match ($operation) {
        'count' => app(StockManager::class)->count($entity, $from, '2', '5', null, 'Concurrent count', $actor, $token),
        'transfer' => app(StockManager::class)->transfer($entity, $from, $to, '3', 'Concurrent branch transfer', null, $actor, $token),
        'assign' => app(EquipmentAssignmentManager::class)->assign($entity, 'Fictional competing recipient', null, $actor, $token),
        'repair' => app(EquipmentLifecycleManager::class)->record($entity, 'repair', null, 'Concurrent repair', $actor, $token),
    };
    echo json_encode(['status' => 'recorded'], JSON_THROW_ON_ERROR)."\n";
} catch (ValidationException $exception) {
    echo json_encode(['status' => 'rejected', 'errors' => $exception->errors()], JSON_THROW_ON_ERROR)."\n";
    exit(2);
}
