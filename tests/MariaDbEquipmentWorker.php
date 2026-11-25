<?php

use App\EquipmentAssignmentManager;
use App\Models\Equipment;
use App\Models\EquipmentAssignment;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../vendor/autoload.php';

[$script, $database, $equipmentId, $actorId, $operation, $assignmentId, $submissionKey] = $argv + array_fill(0, 7, '');
if (! preg_match('/\Am3_equipment_verify_[a-f0-9]{24}\z/', $database)
    || ! ctype_digit($equipmentId) || ! ctype_digit($actorId)
    || ! in_array($operation, ['assign', 'return'], true)
    || ($operation === 'return' && ! ctype_digit($assignmentId))
    || ($submissionKey !== '' && ! Str::isUuid($submissionKey))) {
    throw new RuntimeException('Refusing an unsafe equipment verification target or operation.');
}
foreach (['DB_CONNECTION' => 'mysql', 'DB_DATABASE' => $database, 'DB_URL' => '', 'APP_CONFIG_CACHE' => __DIR__.'/../bootstrap/cache/'.$database.'.php'] as $key => $value) {
    putenv($key.'='.$value);
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
}
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$connection = config('database.connections.mysql');
unset($connection['url']);
$connection['database'] = $database;
$connection['timezone'] = '+00:00';
DB::purge();
config(['database.default' => 'mysql', 'database.connections' => ['mysql' => $connection]]);
if (DB::selectOne('SELECT DATABASE() AS name')->name !== $database) {
    throw new RuntimeException('Worker is not connected to its disposable database.');
}
try {
    $manager = app(EquipmentAssignmentManager::class);
    $equipment = Equipment::findOrFail((int) $equipmentId);
    $actor = User::findOrFail((int) $actorId);
    $assignment = $operation === 'return' ? EquipmentAssignment::findOrFail((int) $assignmentId) : null;
    echo 'READY:'.DB::selectOne('SELECT CONNECTION_ID() AS id')->id."\n";
    flush();
    $record = $operation === 'assign'
        ? $manager->assign($equipment, 'Fictional competing recipient', null, $actor, $submissionKey === '' ? null : $submissionKey)
        : $manager->returnEquipment($equipment, $assignment, $actor, $submissionKey === '' ? null : $submissionKey);
    echo json_encode(['status' => 'recorded', 'assignment_id' => $record->id, 'replayed' => $record->submissionReplayed], JSON_THROW_ON_ERROR)."\n";
} catch (ValidationException $exception) {
    echo json_encode(['status' => 'rejected', 'errors' => $exception->errors()], JSON_THROW_ON_ERROR)."\n";
    exit(2);
}
