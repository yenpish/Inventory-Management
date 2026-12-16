<?php

namespace App\Console\Commands;

use App\Models\User;
use Database\Seeders\DemoInventorySeeder;
use Illuminate\Console\Command;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use RuntimeException;

class PrepareDemo extends Command
{
    protected $signature = 'app:demo {--reset : Reset only the marked local demo database after confirmation} {--account : Privately configure demo administrator credentials}';

    protected $description = 'Prepare fictional inventory_demo data without changing the working connection or environment file';

    public function handle(): int
    {
        $source = config('database.connections.demo');
        if (! app()->environment('local') || ! is_array($source) || ($source['driver'] ?? null) !== 'mysql' || ($source['database'] ?? null) !== 'inventory_demo' || ! empty($source['url'])) {
            $this->error('Refusing: use local environment and the fixed inventory_demo connection only.');

            return self::FAILURE;
        }
        if (($this->option('reset') || $this->option('account')) && ! $this->input->isInteractive()) {
            $this->error('Reset/account configuration requires an interactive terminal.');

            return self::FAILURE;
        }
        $previous = DB::getDefaultConnection();
        config(['database.connections.demo_admin' => [...$source, 'database' => '']]);
        $admin = DB::connection('demo_admin');
        try {
            if ($admin->selectOne('SELECT DATABASE() AS name')->name !== null) {
                throw new RuntimeException('Unsafe demo provisioning connection.');
            }
            $exists = $admin->selectOne('SELECT COUNT(*) AS total FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?', ['inventory_demo'])->total > 0;
            if ($exists) {
                if (DB::connection('demo')->selectOne('SELECT DATABASE() AS name')->name !== 'inventory_demo' || ! Schema::connection('demo')->hasTable('demo_environment') || ! DB::connection('demo')->table('demo_environment')->where('marker', 'inventory-prototype-demo-v1')->exists()) {
                    throw new RuntimeException('Refusing to modify an unmarked existing database.');
                }
            }
            if ($exists && $this->option('reset')) {
                if (! $this->confirm('Permanently reset only inventory_demo on '.$source['host'].'? Working Inventory and Helpdesk are excluded.', false)) {
                    $this->info('Demo reset cancelled.');

                    return self::SUCCESS;
                }
                DB::purge('demo');
                $admin->statement('DROP DATABASE `inventory_demo`');
                $exists = false;
            }
            if (! $exists) {
                $admin->statement('CREATE DATABASE `inventory_demo` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
                if (DB::connection('demo')->selectOne('SELECT DATABASE() AS name')->name !== 'inventory_demo') {
                    throw new RuntimeException('Wrong demo database selected.');
                }
                Schema::connection('demo')->create('demo_environment', function (Blueprint $table): void {
                    $table->string('marker')->primary();
                });
                DB::connection('demo')->table('demo_environment')->insert(['marker' => 'inventory-prototype-demo-v1']);
            }
            DB::setDefaultConnection('demo');
            if (Artisan::call('migrate', ['--database' => 'demo', '--no-interaction' => true]) !== 0) {
                throw new RuntimeException('Demo migrations failed.');
            }
            app(DemoInventorySeeder::class)->run();
            if ($this->option('account')) {
                $email = strtolower(trim((string) $this->ask('Demo administrator email')));
                $password = $this->secret('Choose demo password', false);
                $confirmation = $this->secret('Confirm demo password', false);
                Validator::make(['email' => $email, 'password' => $password, 'password_confirmation' => $confirmation], ['email' => ['required', 'email', 'max:255'], 'password' => ['required', 'string', 'confirmed', Password::min(12)->mixedCase()->numbers()->symbols(),
                    function (string $attribute, mixed $value, \Closure $fail): void {
                        if (is_string($value) && strlen($value) > 72) {
                            $fail('The password must not exceed 72 bytes.');
                        }
                    },
                ]])->validate();
                $user = User::where('email', 'recorder@example.test')->first() ?? User::where('is_admin', true)->firstOrFail();
                $user->email = $email;
                $user->password = $password;
                $user->save();
                $this->info('Demo account configured. No password was printed.');
            }
            $this->info('inventory_demo is ready. No working records or .env settings were changed.');
            $this->line('Use a separate terminal with DB_CONNECTION=demo, SESSION_COOKIE=inventory_demo_session and APP_ENV=local. Serve on port 8010. See docs/DEMO_WALKTHROUGH.md.');

            return self::SUCCESS;
        } finally {
            DB::setDefaultConnection($previous);
            DB::purge('demo');
            DB::purge('demo_admin');
        }
    }
}
