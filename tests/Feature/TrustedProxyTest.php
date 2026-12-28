<?php

use App\AssetLabelQr;
use App\Models\Equipment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())->toBe(':memory:');
    expect(array_keys(config('database.connections')))->toBe(['sqlite']);
    $this->artisan('migrate', ['--database' => 'sqlite', '--no-interaction' => true])->assertSuccessful();
    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.12', 'SERVER_PORT' => '80', 'HTTPS' => 'off']);
});

dataset('inventory proxy requests', [
    'direct local HTTP' => ['http://inventory-management.test', [], false],
    'local forwarding headers ignored' => ['http://inventory-management.test', [
        'X-Forwarded-Proto' => 'https',
        'X-Forwarded-Port' => '443',
        'X-Forwarded-Host' => 'untrusted.example.test',
    ], false],
    'forwarded HTTPS' => ['https://inventory-proxy.example.test', [
        'X-Forwarded-Proto' => 'https',
        'X-Forwarded-Port' => '8443',
        'X-Forwarded-For' => '198.51.100.20',
        'X-Forwarded-Host' => 'untrusted.example.test',
        'X-Forwarded-Prefix' => '/untrusted',
    ], true],
    'forwarded HTTP' => ['http://inventory-proxy.example.test', [
        'X-Forwarded-Proto' => 'http',
        'X-Forwarded-Port' => '80',
    ], true],
]);

function configureInventoryProxyForTest(bool $railway): void
{
    $key = 'RAILWAY_ENVIRONMENT_ID';
    $originalEnvironment = $_ENV[$key] ?? null;
    $originalServer = $_SERVER[$key] ?? null;
    $originalProcess = getenv($key);
    try {
        unset($_ENV[$key], $_SERVER[$key]);
        putenv($key);
        if ($railway) {
            $_ENV[$key] = 'fictional-railway-environment';
            $_SERVER[$key] = 'fictional-railway-environment';
            putenv($key.'=fictional-railway-environment');
        }
        config(['trustedproxy' => require config_path('trustedproxy.php')]);
    } finally {
        unset($_ENV[$key], $_SERVER[$key]);
        if ($originalEnvironment !== null) {
            $_ENV[$key] = $originalEnvironment;
        }
        if ($originalServer !== null) {
            $_SERVER[$key] = $originalServer;
        }
        putenv($originalProcess === false ? $key : $key.'='.$originalProcess);
    }
}

test('login asset URLs and form actions use the original request scheme', function (string $publicUrl, array $headers, bool $railway) {
    configureInventoryProxyForTest($railway);
    config(['app.url' => $publicUrl, 'app.asset_url' => null]);
    Storage::fake('proxy-assets');
    Storage::disk('proxy-assets')->put('build/manifest.json', json_encode([
        'resources/css/app.css' => ['file' => 'assets/proxy-app.css', 'src' => 'resources/css/app.css', 'isEntry' => true],
        'resources/js/app.js' => ['file' => 'assets/proxy-app.js', 'src' => 'resources/js/app.js', 'isEntry' => true],
    ], JSON_THROW_ON_ERROR));
    $this->app->usePublicPath(Storage::disk('proxy-assets')->path(''));
    $this->withVite();
    $backendUrl = 'http://'.parse_url($publicUrl, PHP_URL_HOST);

    $this->get($backendUrl.'/login', $headers)->assertOk()
        ->assertSee('href="'.$publicUrl.'/build/assets/proxy-app.css"', false)
        ->assertSee('src="'.$publicUrl.'/build/assets/proxy-app.js"', false)
        ->assertSee('action="'.$publicUrl.'/login"', false)
        ->assertSee('name="_token"', false)
        ->assertDontSee('untrusted.example.test')->assertDontSee('/untrusted/');
})->with('inventory proxy requests');

test('authentication redirects forms and QR links retain the external URL', function (string $publicUrl, array $headers, bool $railway) {
    configureInventoryProxyForTest($railway);
    config(['app.url' => $publicUrl]);
    $backendUrl = 'http://'.parse_url($publicUrl, PHP_URL_HOST);
    $user = User::factory()->create(['email' => 'proxy-viewer@example.test', 'password' => 'FictionalProxy!123']);
    $unit = Equipment::factory()->create();

    $this->get($backendUrl.'/equipment/'.$unit->id, $headers)
        ->assertRedirect($publicUrl.'/login')
        ->assertSessionHas('url.intended', $publicUrl.'/equipment/'.$unit->id);
    $this->post($backendUrl.'/login', ['email' => $user->email, 'password' => 'FictionalProxy!123'], $headers)
        ->assertSessionHasNoErrors()->assertRedirect($publicUrl.'/equipment/'.$unit->id);
    $this->assertAuthenticatedAs($user);
    $this->get($backendUrl.'/login', $headers)->assertRedirect($publicUrl.'/dashboard');
    $this->get($backendUrl.'/equipment/'.$unit->id.'/label', $headers)->assertOk()
        ->assertSee('href="'.$publicUrl.'/equipment/'.$unit->id.'"', false)
        ->assertSee('action="'.$publicUrl.'/logout"', false)
        ->assertSee('action="'.$publicUrl.'/find"', false)
        ->assertDontSee('Label links use');
    expect(app(AssetLabelQr::class)->url($unit))->toBe($publicUrl.'/equipment/'.$unit->id);
    $this->post($backendUrl.'/logout', [], $headers)->assertRedirect($publicUrl.'/login');
    $this->assertGuest();
})->with('inventory proxy requests');
