<?php

use App\Entries\Page;
use App\Facades\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

use function Pest\Laravel\artisan;
use function Pest\Laravel\assertDatabaseCount;
use function Pest\Laravel\assertDatabaseHas;

beforeEach(function () {
    foreach (Schema::getTableListing() as $table) {
        Schema::drop($table);
    }

    $this->environmentPath = storage_path('framework/testing/install-'.Str::random());
    File::ensureDirectoryExists($this->environmentPath);
    app()->useEnvironmentPath($this->environmentPath);
    config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
});

afterEach(function () {
    File::deleteDirectory($this->environmentPath);
});

test('runs migrations and installs a site on an empty database', function () {
    artisan('index:install', ['--name' => 'My site', '--admin-password' => 'secret-password'])
        ->expectsQuestion('Site domain', 'example.com')
        ->expectsQuestion('Admin name', 'Taylor')
        ->expectsQuestion('Admin email', 'taylor@example.com')
        ->expectsOutput('Site installed successfully.')
        ->doesntExpectOutputToContain('Admin password')
        ->assertSuccessful();

    assertDatabaseHas('sites', ['domain' => 'example.com', 'path' => '/']);
    assertDatabaseCount('sites', 1);
    assertDatabaseCount('settings', 7);
    assertDatabaseHas('settings', ['key' => 'site_name', 'value' => json_encode('My site')]);
    assertDatabaseHas('settings', ['key' => 'locale', 'value' => json_encode('en')]);
    assertDatabaseHas('settings', ['key' => 'active_theme', 'value' => json_encode('howdy')]);
    assertDatabaseHas('settings', ['key' => 'active_plugins', 'value' => json_encode(['blog'])]);
    expect(Setting::query()->where('autoload', false)->pluck('key')->all())->toBe(['default_role']);

    $admin = User::sole();

    expect($admin->email)->toBe('taylor@example.com')
        ->and(Hash::check('secret-password', $admin->password))->toBeTrue()
        ->and($admin->hasVerifiedEmail())->toBeTrue()
        ->and($admin->getRoles())->toBe(['administrator'])
        ->and(Role::list()->keys()->all())->toBe(['administrator', 'member'])
        ->and(Role::abilities('administrator'))->toBe(['entries.manage', 'entries.file.manage', 'users.manage', 'themes.manage', 'plugins.manage', 'health.manage', 'jobs.manage', 'schedule.manage', 'settings.manage', 'sites.manage', 'logs.manage'])
        ->and(Role::abilities('member'))->toBe([])
        ->and(Setting::get('default_role'))->toBe('member')
        ->and(Page::for('home')?->name)->toBe('Home')
        ->and(Page::for('home')->user_id)->toBe($admin->id)
        ->and(page_url('home'))->toBe(url('/'));
});

test('generates and shows the admin password when none is given', function () {
    artisan('index:install', ['--name' => 'My site', '--domain' => 'example.com', '--admin-name' => 'Taylor', '--admin-email' => 'taylor@example.com'])
        ->expectsOutputToContain('Admin password: ')
        ->assertSuccessful();

    expect(User::sole()->hasRole('administrator'))->toBeTrue();
});

test('creates the environment file with an application key when both are missing', function () {
    config(['app.key' => '']);
    app()->instance('env', 'production');

    artisan('index:install', ['--name' => 'My site', '--domain' => 'example.com', '--admin-name' => 'Taylor', '--admin-email' => 'taylor@example.com'])
        ->assertSuccessful();

    expect(config('app.key'))->toStartWith('base64:')
        ->and(File::get(app()->environmentFilePath()))->toContain('APP_KEY='.config('app.key')."\n", 'DB_CONNECTION=');
});

test('adds an application key to an existing environment file', function () {
    config(['app.key' => '']);
    File::put(app()->environmentFilePath(), "APP_NAME=Mine\nAPP_KEY=\n");

    artisan('index:install', ['--name' => 'My site', '--domain' => 'example.com', '--admin-name' => 'Taylor', '--admin-email' => 'taylor@example.com'])
        ->assertSuccessful();

    expect(File::get(app()->environmentFilePath()))->toBe("APP_NAME=Mine\nAPP_KEY=".config('app.key')."\n");
});

test('leaves the environment file alone when an application key is set', function () {
    artisan('index:install', ['--name' => 'My site', '--domain' => 'example.com', '--admin-name' => 'Taylor', '--admin-email' => 'taylor@example.com'])
        ->assertSuccessful();

    expect(File::exists(app()->environmentFilePath()))->toBeFalse();
});
