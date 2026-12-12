<?php

use App\Facades\SiteHealth as SiteHealthFacade;
use App\Foundation\SiteHealth;
use App\Health\Result;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Symfony\Component\Console\Output\BufferedOutput;

use function Pest\Laravel\artisan;

/**
 * @param  array<string, Closure(): Result>  $checks
 */
function commandSiteHealth(array $checks): SiteHealth
{
    $health = new SiteHealth(app());

    foreach ($checks as $key => $check) {
        $health->register($key, ['check' => $check], 'core');
    }

    SiteHealthFacade::swap($health);

    return $health;
}

test('lists the results of the checks, failing when one finds a critical issue', function () {
    commandSiteHealth([
        'https' => fn (): Result => Result::good('Your site uses HTTPS')->description('Nothing to do.'),
        'mail' => fn (): Result => Result::recommended('Emails are not sent')->description('Configure a <smtp> mailer.'),
        'scheduler' => fn (): Result => Result::critical('The scheduler does not run'),
    ]);

    $exitCode = Artisan::call('index:health', [], $output = new BufferedOutput);

    expect($exitCode)->toBe(Command::FAILURE)
        ->and($output->fetch())
        ->toMatch('/The scheduler does not run \.+ Reliability CRITICAL\s*\n\s*Emails are not sent \.+ Reliability RECOMMENDED\s*\n\s*Configure a <smtp> mailer\.\n\s*Your site uses HTTPS \.+ Reliability GOOD\s*\n/')
        ->not->toContain('Nothing to do.');
});

test('succeeds without critical issues', function () {
    commandSiteHealth(['mail' => fn (): Result => Result::recommended('Emails are not sent')]);

    artisan('index:health')->assertSuccessful();
});

test('shows the information about the site', function () {
    commandSiteHealth([])->registerInfo('server', ['values' => fn (): array => ['PHP version' => '8.5.0', 'OPcache' => false]], 'core');

    $exitCode = Artisan::call('index:health', ['--info' => true], $output = new BufferedOutput);

    expect($exitCode)->toBe(Command::SUCCESS)
        ->and($output->fetch())->toMatch('/Server \.+\s*\n\s*PHP version \.+ 8\.5\.0\s*\n\s*OPcache \.+ No\s*\n/');
});
