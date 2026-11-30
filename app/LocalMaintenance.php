<?php

namespace App;

use Closure;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class LocalMaintenance
{
    private int $depth = 0;

    public function path(): string
    {
        return storage_path('app/private/local-maintenance.grant');
    }

    public function candidate(): bool
    {
        return app()->environment('local') && config('local-maintenance.enabled') && File::exists($this->path());
    }

    public function identity(): array
    {
        $connection = DB::connection();
        $database = $connection->getDatabaseName();
        abort_unless(app()->environment('local') && in_array(DB::getDefaultConnection(), ['mysql', 'mariadb', 'demo'], true)
            && in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)
            && in_array($database, ['inventory_management', 'inventory_demo'], true)
            && in_array($connection->getConfig('host'), ['localhost', '127.0.0.1', '::1'], true)
            && empty($connection->getConfig('url')) && empty($connection->getConfig('unix_socket')),
            403, 'Local maintenance requires a verified local Inventory connection.');
        if ($database === 'inventory_demo') {
            app(DemoWorkspace::class)->assertSafe();
        } else {
            abort_if(DB::getDefaultConnection() === 'demo', 403);
        }
        $server = $connection->selectOne('SELECT DATABASE() AS name, @@hostname AS host, @@port AS port, @@datadir AS directory');
        abort_unless($server->name === $database && strcasecmp($server->host, gethostname()) === 0
            && (int) $server->port === (int) $connection->getConfig('port'), 403, 'The actual database server does not match this local machine.');

        return ['database' => $database, 'connection' => DB::getDefaultConnection(), 'host' => $server->host,
            'port' => (int) $server->port, 'directory' => $server->directory, 'project' => base_path()];
    }

    public function enable(array $identity): void
    {
        abort_unless(config('local-maintenance.enabled') && $identity === $this->identity(), 403);
        File::ensureDirectoryExists(dirname($this->path()));
        File::put($this->path(), Crypt::encryptString(json_encode(['identity' => $identity, 'nonce' => (string) Str::uuid(), 'expires' => now()->addHours(8)->timestamp], JSON_THROW_ON_ERROR)));
    }

    public function assertSafe(): array
    {
        $identity = $this->identity();
        abort_unless(config('local-maintenance.enabled') && File::exists($this->path()), 403, 'Enable local maintenance from the terminal first.');
        try {
            $grant = json_decode(Crypt::decryptString(File::get($this->path())), true, flags: JSON_THROW_ON_ERROR);
        } catch (\Throwable $exception) {
            abort(403, 'Invalid local maintenance grant. Enable it again from the terminal.');
        }
        abort_unless(($grant['identity'] ?? null) === $identity && ($grant['expires'] ?? 0) > now()->timestamp && is_string($grant['nonce'] ?? null),
            403, 'Local maintenance grant expired or belongs to another server. Enable it again.');

        return [...$identity, 'nonce' => $grant['nonce']];
    }

    public function withLock(Closure $operation): mixed
    {
        $identity = $this->assertSafe();
        if ($this->depth > 0) {
            return $operation();
        }
        $connection = DB::connection();
        $name = 'inventory-maintenance:'.substr(hash('sha256', json_encode(array_diff_key($identity, ['nonce' => true]), JSON_THROW_ON_ERROR)), 0, 40);
        abort_unless((int) $connection->selectOne('SELECT GET_LOCK(?, 15) AS acquired', [$name])->acquired === 1, 409, 'Inventory is busy. Try again.');
        $this->depth++;
        try {
            return $operation();
        } finally {
            $this->depth--;
            $connection->selectOne('SELECT RELEASE_LOCK(?) AS released', [$name]);
        }
    }
}
