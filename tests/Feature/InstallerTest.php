<?php

use App\Entries\Page;
use App\Models\Setting;
use App\Models\Site;
use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

use function Pest\Laravel\assertDatabaseCount;
use function Pest\Laravel\withoutVite;

/**
 * Boot the site of the request like a web request does, which the console the tests run in skips.
 *
 * @param  array<string, string>  $data
 * @param  array<string, string>  $server
 */
function requestInstaller(string $method, string $url, array $data = [], array $server = []): TestResponse
{
    $request = Request::create($url, $method, $data, server: $server);
    app()->instance('request', $request);

    try {
        (fn () => $this->bootRequestSite())->call(app()->getProvider(AppServiceProvider::class));
    } catch (Throwable $exception) {
        return TestResponse::fromBaseResponse(app(ExceptionHandler::class)->render($request, $exception));
    }

    return TestResponse::fromBaseResponse(response('Site booted'));
}

beforeEach(function () {
    Site::query()->delete();
    DB::table('sqlite_sequence')->where('name', 'sites')->delete();
    app()->forgetInstance(Site::class);

    $this->environmentPath = storage_path('framework/testing/installer-'.Str::random());
    File::ensureDirectoryExists($this->environmentPath);
    app()->useEnvironmentPath($this->environmentPath);
    config(['app.key' => '']);
    withoutVite();

    $this->form = [
        'site_name' => 'My site',
        'name' => 'Taylor',
        'email' => 'taylor@example.com',
        'password' => 'secret-password',
        'password_confirmation' => 'secret-password',
    ];
});

afterEach(function () {
    File::deleteDirectory($this->environmentPath);
    Request::setTrustedProxies([], Request::getTrustedHeaderSet());
});

test('shows the installer without an application key, sending other paths to it', function () {
    requestInstaller('GET', 'http://localhost/')->assertOk()->assertSee('Install your site');
    requestInstaller('GET', 'http://localhost/dashboard')->assertRedirect('/');

    expect(File::exists(app()->environmentFilePath()))->toBeFalse();
});

test('shows the installer before the database is migrated', function () {
    Schema::drop('sites');

    requestInstaller('GET', 'http://localhost/')->assertOk()->assertSee('Install your site');
});

test('installs the site on the requested domain', function () {
    requestInstaller('POST', 'http://example.com/', $this->form)->assertRedirect('http://example.com/dashboard');

    $site = Site::sole();
    $admin = User::sole();

    expect($site->domain)->toBe('example.com')
        ->and($site->isMain())->toBeTrue()
        ->and(Setting::get('site_name'))->toBe('My site')
        ->and($admin->email)->toBe('taylor@example.com')
        ->and(Hash::check('secret-password', $admin->password))->toBeTrue()
        ->and($admin->getRoles())->toBe(['administrator'])
        ->and(Page::for('home'))->not->toBeNull()
        ->and(config('app.key'))->toStartWith('base64:')
        ->and(File::get(app()->environmentFilePath()))->toContain('APP_KEY='.config('app.key')."\n");
});

test('shows validation errors, keeping the input besides passwords', function () {
    requestInstaller('POST', 'http://localhost/', [...$this->form, 'email' => 'not-an-email', 'password_confirmation' => 'other-password'])
        ->assertUnprocessable()
        ->assertSee('The email field must be a valid email address.')
        ->assertSee('The password field confirmation does not match.')
        ->assertSee('value="My site"', false)
        ->assertDontSee('secret-password');

    assertDatabaseCount('sites', 0);
    assertDatabaseCount('users', 0);
});

test('rejects forms submitted from another site', function () {
    requestInstaller('POST', 'http://localhost/', $this->form, ['HTTP_ORIGIN' => 'http://evil.example'])->assertForbidden();

    assertDatabaseCount('sites', 0);
});

test('is not available once a site is installed', function () {
    Site::factory()->create(['domain' => 'localhost']);

    requestInstaller('POST', 'http://localhost/', $this->form)->assertSee('Site booted');
    requestInstaller('POST', 'http://unknown.example/', $this->form)->assertNotFound();

    assertDatabaseCount('users', 0);
});

test('does not install when the environment file cannot be written', function () {
    File::put(app()->environmentFilePath(), "APP_KEY=\n");
    File::chmod(app()->environmentFilePath(), 0444);

    requestInstaller('POST', 'http://localhost/', $this->form)->assertUnprocessable()->assertSee('The .env file is not writable.');

    assertDatabaseCount('sites', 0);
})->skip(fn () => function_exists('posix_getuid') && posix_getuid() === 0, 'Root can write to any file.');

test('uses the scheme and domain told by trusted proxies only', function (?string $proxies, string $url) {
    config(['trustedproxy.proxies' => $proxies]);

    requestInstaller('POST', 'http://localhost/', $this->form, [
        'REMOTE_ADDR' => '10.0.0.1',
        'HTTP_X_FORWARDED_PROTO' => 'https',
        'HTTP_X_FORWARDED_HOST' => 'example.com',
        'HTTP_X_FORWARDED_PORT' => '443',
    ])->assertRedirect($url);

    expect(Site::sole()->domain)->toBe(parse_url($url, PHP_URL_HOST));
})->with([
    'trusted' => ['10.0.0.0/8', 'https://example.com/dashboard'],
    'not trusted' => [null, 'http://localhost/dashboard'],
]);
