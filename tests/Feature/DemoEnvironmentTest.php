<?php

use Database\Seeders\DemoInventorySeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())->toBe(':memory:');
});
test('demo setup refuses a non local environment before touching any server', function () {
    $this->artisan('app:demo', ['--no-interaction' => true])->expectsOutputToContain('Refusing')->assertFailed();
});
test('demo reset rejects working and unknown database configurations before connecting', function (string $database) {
    app()->detectEnvironment(fn () => 'local');
    config(['database.connections.demo' => ['driver' => 'mysql', 'database' => $database, 'host' => '127.0.0.1', 'url' => null]]);
    $this->artisan('app:demo', ['--reset' => true, '--no-interaction' => true])->expectsOutputToContain('Refusing')->assertFailed();
})->with(['inventory_management', 'helpdesk', 'other_database']);

test('demo setup rejects a connection URL override before connecting', function () {
    app()->detectEnvironment(fn () => 'local');
    config(['database.connections.demo' => ['driver' => 'mysql', 'database' => 'inventory_demo', 'host' => '127.0.0.1', 'url' => 'mysql://localhost/other_database']]);
    $this->artisan('app:demo', ['--no-interaction' => true])->expectsOutputToContain('Refusing')->assertFailed();
});
test('demo reset requires interactive confirmation and seeder refuses the normal isolated database', function () {
    app()->detectEnvironment(fn () => 'local');
    config(['database.connections.demo' => ['driver' => 'mysql', 'database' => 'inventory_demo', 'host' => '127.0.0.1', 'url' => null]]);
    $this->artisan('app:demo', ['--reset' => true, '--no-interaction' => true])->expectsOutputToContain('requires an interactive terminal')->assertFailed();
    expect(fn () => app(DemoInventorySeeder::class)->run())->toThrow(RuntimeException::class);
});
