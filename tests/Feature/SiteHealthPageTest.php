<?php

use App\Enums\HealthCategory;
use App\Facades\SiteHealth as SiteHealthFacade;
use App\Foundation\SiteHealth;
use App\Health\Result;
use App\Models\User;
use Illuminate\Support\Js;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(function () {
    actingAs(tap(User::factory()->create())->grantAbilities(['health.manage']));

    $health = new SiteHealth(app());
    $health->register('https', ['category' => HealthCategory::Security, 'check' => fn (): Result => Result::good('Your site uses HTTPS')], 'core');
    $health->register('mail', ['check' => fn (): Result => Result::recommended('Emails are not sent')->description('Set `MAIL_MAILER` to <smtp>.')->link('Mail settings', '/dashboard/settings/mail')], 'core');
    $health->register('feeds', ['check' => fn (): Result => Result::critical('Feeds cannot be imported')], 'plugins/blog');
    $health->registerInfo('server', ['values' => fn (): array => ['PHP version' => '8.5.0', 'OPcache' => true]], 'core');
    SiteHealthFacade::swap($health);
});

test('users without the ability cannot see the site\'s health', function () {
    get(route('dashboard.health'))->assertOk();
    get(route('dashboard.home'))->assertSee(route('dashboard.health'));

    actingAs(User::factory()->create());

    get(route('dashboard.health'))->assertForbidden();
    get(route('dashboard.home'))->assertDontSee(route('dashboard.health'));
    Livewire::withoutLazyLoading()->test('health.status')->assertForbidden();
});

test('lists the critical issues, then the recommended improvements, then the passed checks, with how to fix them', function () {
    Livewire::test('pages::dashboard.health')
        ->assertSeeText('Your site has critical issues')
        ->assertSeeTextInOrder([
            '1 critical issue', 'Feeds cannot be imported', 'Reliability', 'plugins/blog',
            '1 recommended improvement', 'Emails are not sent', 'Reliability', 'Mail settings',
            '1 passed check', 'Your site uses HTTPS', 'Security',
        ])
        ->assertSeeHtml('Set <code class="bg-muted rounded px-1 py-0.5 font-mono text-xs">MAIL_MAILER</code> to &lt;smtp&gt;.')
        ->assertSeeHtml('href="/dashboard/settings/mail"');
});

test('shows the other results first, then runs the async checks once the page has loaded', function () {
    SiteHealthFacade::register('license', ['async' => true, 'check' => fn (): Result => Result::critical('The license expired')], 'plugins/example');

    Livewire::test('pages::dashboard.health')
        ->assertSeeText(['Running 1 more check…', 'Feeds cannot be imported'])
        ->assertSeeHtml('wire:init="runAsyncChecks"')
        ->assertDontSeeText('The license expired')
        ->call('runAsyncChecks')
        ->assertSeeTextInOrder(['2 critical issues', 'The license expired'])
        ->assertDontSeeText('Running 1 more check…');

    Livewire::test('pages::dashboard.health')
        ->call('check')
        ->assertSeeText('The license expired');
});

test('shows the information about the site, ready to copy', function () {
    Livewire::test('pages::dashboard.health')
        ->assertSeeTextInOrder(['Server', 'PHP version', '8.5.0', 'OPcache', 'Yes'])
        ->assertSee((string) Js::from("### Server\n\nPHP version: 8.5.0\nOPcache: Yes"), false);
});

test('the dashboard sums up the site\'s health, listing the issues to look at first', function () {
    get(route('dashboard.home'))->assertOk()->assertSeeLivewire('health.status');

    Livewire::withoutLazyLoading()->test('health.status')
        ->assertSeeTextInOrder(['Site Health', 'Your site has critical issues', '1 critical issue', '1 recommended improvement', 'Feeds cannot be imported', 'Emails are not sent', 'Open Site Health'])
        ->assertDontSeeText('Your site uses HTTPS');
});

test('the dashboard shows the card right away, unless async checks would hold it up', function () {
    get(route('dashboard.home'))->assertSeeText('Feeds cannot be imported')->assertDontSeeText('Checking the site…');

    SiteHealthFacade::register('license', ['async' => true, 'check' => fn (): Result => Result::critical('The license expired')], 'plugins/example');

    get(route('dashboard.home'))->assertSeeText('Checking the site…')->assertDontSeeText('Feeds cannot be imported');
});

test('the dashboard tells when every check passed', function () {
    $health = new SiteHealth(app());
    $health->register('https', ['check' => fn (): Result => Result::good('Your site uses HTTPS')], 'core');
    SiteHealthFacade::swap($health);

    Livewire::withoutLazyLoading()->test('health.status')->assertSeeText(['Your site is in good health', 'Every check passed.']);
});
