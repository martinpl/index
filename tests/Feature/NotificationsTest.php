<?php

use App\Facades\Action;
use App\Facades\Plugin;
use App\Facades\Role;
use App\Models\DatabaseNotification;
use App\Models\Setting;
use App\Models\Site;
use App\Models\User;
use App\Notifications\Notice;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Notifier\NotifierServiceProvider;
use Tests\Concerns\ChangesPackages;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\get;
use function Pest\Laravel\travel;

pest()->use(ChangesPackages::class);

test('shows the notifications sent to the user in the admin bar, with the buttons that do something', function () {
    Action::add('seo.update', fn () => null);
    $user = User::factory()->create();
    Notice::make('Plugin update available')
        ->body('SEO Toolkit 2.4.0 is available.')
        ->link('View plugins', '/dashboard/plugins')
        ->action('Update now', 'seo.update')->primary()
        ->action('Snooze', 'reminders.snooze')
        ->sendTo($user);
    $notification = $user->notifications()->sole();
    $notification->forceFill(['data' => [...$notification->data, 'buttons' => [...$notification->data['buttons'], ['label' => 'Remind me', 'url' => null]]]])->save();
    Notice::make('New user registered')->sendTo(User::factory()->create());
    actingAs($user);

    get(route('dashboard.home'))
        ->assertOk()
        ->assertSeeText(['Plugin update available', 'SEO Toolkit 2.4.0 is available.', 'View plugins', 'Update now'])
        ->assertSee('href="/dashboard/plugins"', false)
        ->assertDontSeeText(['Snooze', 'Remind me', 'New user registered']);
});

test('escapes the content of notifications', function () {
    $user = User::factory()->create();
    Notice::make('<script>alert(1)</script>')->link('<b>View</b>', '/')->sendTo($user);
    actingAs($user);

    get(route('dashboard.home'))
        ->assertOk()
        ->assertSee(['&lt;script&gt;alert(1)&lt;/script&gt;', '&lt;b&gt;View&lt;/b&gt;'], false)
        ->assertDontSee(['<script>alert(1)</script>', '<b>View</b>'], false);
});

test('styles the last button added', function () {
    $user = User::factory()->create();

    Notice::make('New comment')
        ->link('View', '/')
        ->action('Approve', 'approve-comment')->primary()
        ->action('Delete', 'delete-comment')->destructive()
        ->sendTo($user);

    expect(array_column($user->notifications()->sole()->data['buttons'], 'variant', 'label'))
        ->toBe(['View' => 'outline', 'Approve' => 'default', 'Delete' => 'destructive']);
});

test('rejects styling a button before adding one', function () {
    Notice::make('New comment')->primary();
})->throws(LogicException::class, 'Add a button to the notification before styling it.');

describe('sending', function () {
    test('sends to the users, those of the roles and those who may do the abilities, each once', function () {
        Role::create('editor');
        Role::create('moderator');
        Role::grant('moderator', ['comments.manage']);
        $given = User::factory()->create();
        $editor = tap(User::factory()->create())->giveRole('editor');
        $moderator = tap(User::factory()->create())->giveRole('moderator');
        $granted = tap(User::factory()->create())->grantAbilities(['comments.manage']);
        $both = tap(User::factory()->create())->giveRole('editor');
        $both->grantAbilities(['comments.manage']);
        $other = tap(User::factory()->create())->grantAbilities(['users.manage']);

        $sent = Notice::make('New comment')->sendTo($given, roles: 'editor', abilities: ['comments.manage']);

        expect($sent)->toBe(5)
            ->and(DatabaseNotification::query()->pluck('notifiable_id')->sort()->values()->all())
            ->toBe(collect([$given, $editor, $moderator, $granted, $both])->pluck('id')->sort()->values()->all())
            ->and($other->notifications()->count())->toBe(0);
    });

    test('sends to nobody without recipients', function () {
        User::factory()->create();

        expect(Notice::make('New comment')->sendTo(roles: 'editor'))->toBe(0)
            ->and(DatabaseNotification::query()->count())->toBe(0);
    });
});

test('lists every unread notification and the latest read ones', function () {
    $user = User::factory()->create();
    Notice::make('Unread')->sendTo($user);
    travel(1)->minute();
    foreach (range(1, 20) as $number) {
        Notice::make("Read {$number}")->sendTo($user);
        travel(1)->minute();
    }
    $user->notifications()->whereLike('data', '%Read %')->update(['read_at' => now()]);
    actingAs($user);

    $listed = Livewire::test('admin-bar.notifications')->instance()->notifications->pluck('data.title');

    expect($listed)->toHaveCount(20)
        ->toContain('Unread', 'Read 20', 'Read 2')
        ->not->toContain('Read 1');
});

test('marks only the notifications of the user read', function () {
    $user = User::factory()->create();
    Notice::make('Backup finished')->sendTo($user);
    Notice::make('New comment')->sendTo($user);
    $other = User::factory()->create();
    Notice::make('New user registered')->sendTo($other);
    actingAs($user);

    Livewire::test('admin-bar.notifications')
        ->call('markAsRead', [$user->notifications()->first()->id, $other->notifications()->sole()->id]);

    expect($user->unreadNotifications()->count())->toBe(1)
        ->and($other->unreadNotifications()->count())->toBe(1);
});

test('marks every notification of the user read at once', function () {
    $user = User::factory()->create();
    Notice::make('Backup finished')->sendTo($user);
    Notice::make('New comment')->sendTo($user);
    $other = User::factory()->create();
    Notice::make('New user registered')->sendTo($other);
    actingAs($user);

    Livewire::test('admin-bar.notifications')->call('markAllAsRead');

    expect($user->unreadNotifications()->count())->toBe(0)
        ->and($other->unreadNotifications()->count())->toBe(1);
});

describe('an action button', function () {
    test('runs its hook with the notification and its arguments, then deletes the notification', function () {
        $ran = null;
        Action::add('approve-comment', function (DatabaseNotification $notification, array $arguments) use (&$ran): void {
            $ran = [$notification->data['title'], $arguments];
        });
        $user = User::factory()->create();
        Notice::make('New comment')->action('Approve', 'approve-comment', ['comment' => 7])->sendTo($user);
        actingAs($user);

        Livewire::test('admin-bar.notifications')
            ->call('runAction', $user->notifications()->sole()->id, 0)
            ->assertReturned(true);

        expect($ran)->toBe(['New comment', ['comment' => 7]])
            ->and($user->notifications()->count())->toBe(0);
    });

    test('returns 404 for a notification of another user', function () {
        $ran = false;
        Action::add('approve-comment', function () use (&$ran): void {
            $ran = true;
        });
        $other = User::factory()->create();
        Notice::make('New comment')->action('Approve', 'approve-comment')->sendTo($other);
        actingAs(User::factory()->create());

        Livewire::test('admin-bar.notifications')
            ->call('runAction', $other->notifications()->sole()->id, 0)
            ->assertNotFound();

        expect($ran)->toBeFalse()
            ->and($other->notifications()->count())->toBe(1);
    });

    test('returns 404 for a link button or a hook without callbacks', function (Notice $notice) {
        $user = User::factory()->create();
        $notice->sendTo($user);
        actingAs($user);

        Livewire::test('admin-bar.notifications')
            ->call('runAction', $user->notifications()->sole()->id, 0)
            ->assertNotFound();

        expect($user->notifications()->count())->toBe(1);
    })->with([
        'link' => fn () => Notice::make('New comment')->link('View', '/'),
        'hook without callbacks' => fn () => Notice::make('Reminder')->action('Snooze', 'reminders.snooze'),
    ]);
});

describe('a notification of a package', function () {
    beforeEach(function (): void {
        File::ensureDirectoryExists(base_path('plugins/notifier/src'));
        File::put(base_path('plugins/notifier/composer.json'), json_encode([
            'name' => 'index/notifier',
            'autoload' => ['psr-4' => ['Notifier\\' => 'src/']],
            'extra' => ['index' => ['name' => 'Notifier']],
        ]));
        File::put(base_path('plugins/notifier/src/NotifierServiceProvider.php'), <<<'PHP'
            <?php

            namespace Notifier;

            use App\Support\PackageServiceProvider;

            class NotifierServiceProvider extends PackageServiceProvider {}
            PHP);
        Setting::set('active_plugins', ['notifier'], 'core', autoload: true);
        Plugin::boot();
    });

    afterEach(function (): void {
        File::deleteDirectory(base_path('plugins/notifier'));
    });

    test('shows the name of the package', function () {
        $user = User::factory()->create();
        NotifierServiceProvider::notice('New comment')->sendTo($user);
        actingAs($user);

        get(route('dashboard.home'))->assertOk()->assertSee('Notifier &middot;', false);
        expect($user->notifications()->sole()->owner)->toBe('plugins/notifier');
    });

    test('runs its action hooks by the name given', function () {
        $ran = false;
        Action::add('notifier.approve-comment', function () use (&$ran): void {
            $ran = true;
        });
        $user = User::factory()->create();
        NotifierServiceProvider::notice('New comment')->action('Approve', 'notifier.approve-comment')->sendTo($user);
        actingAs($user);

        Livewire::test('admin-bar.notifications')->call('runAction', $user->notifications()->sole()->id, 0);

        expect($ran)->toBeTrue();
    });

    test('is hidden, and left unread, while the package is inactive', function () {
        $user = User::factory()->create();
        NotifierServiceProvider::notice('New comment')->sendTo($user);
        Notice::make('Backup finished')->sendTo($user);
        Plugin::deactivate('notifier');
        actingAs($user);

        Livewire::test('admin-bar.notifications')
            ->assertSee('Backup finished')
            ->assertDontSee('New comment')
            ->call('markAllAsRead');

        expect(DatabaseNotification::query()->whereNull('read_at')->sole()->data['title'])->toBe('New comment');
    });

    test('is deleted with the package', function () {
        $user = User::factory()->create();
        NotifierServiceProvider::notice('New comment')->sendTo($user);
        Notice::make('Backup finished')->sendTo($user);

        Plugin::purge('notifier');

        expect($user->notifications()->sole()->data['title'])->toBe('Backup finished');
    });
});

test('stores the notifications of each site in its own table', function () {
    $site = Site::factory()->create();
    $site->execute(fn () => Notice::make('Backup finished')->sendTo(User::factory()->create()));
    actingAs($user = User::factory()->create());

    get(route('dashboard.home'))->assertOk()->assertDontSeeText('Backup finished');
    expect($user->notifications()->count())->toBe(0)
        ->and($site->execute(fn (): int => DatabaseNotification::query()->count()))->toBe(1);
});

test('deletes the notifications read over 30 days ago when pruned', function () {
    $user = User::factory()->create();
    foreach (['Read long ago', 'Read recently', 'Unread'] as $title) {
        Notice::make($title)->sendTo($user);
    }
    $user->notifications()->whereLike('data', '%Read long ago%')->update(['read_at' => now()->subDays(30)]);
    $user->notifications()->whereLike('data', '%Read recently%')->update(['read_at' => now()->subDays(29)]);

    artisan('model:prune', ['--model' => DatabaseNotification::class])->assertSuccessful();

    expect($user->notifications()->pluck('data')->pluck('title')->sort()->values()->all())->toBe(['Read recently', 'Unread']);
});
