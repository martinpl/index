<?php

use App\Enums\EntryStatus;
use App\Facades\AdminBar;
use App\Facades\DashboardMenu;
use App\Facades\EntryType;
use App\Facades\Plugin;
use App\Models\Entry;
use App\Models\Setting;
use App\Models\User;
use Comments\Entries\Comment;
use Comments\Enums\CommentStatus;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(function (): void {
    Setting::set('active_plugins', ['comments'], 'core');
    Plugin::boot();
    EntryType::register('post', ['features' => ['comments']], 'core');
    actingAs(tap(User::factory()->create())->grantAbilities(['entries.manage']));
});

function commentsPage(): Testable
{
    return Livewire::test('comments::comments');
}

/**
 * A comment of a guest on a post named `Hello`, pending unless told otherwise.
 *
 * @param  array<string, mixed>  $attributes
 */
function guestComment(array $attributes = []): Comment
{
    $post = Entry::factory()->published()->create(['type' => 'post', 'name' => 'Hello']);

    return tap(Comment::create([
        'name' => 'Ada',
        'content' => 'Nice post',
        'parent_id' => $post->id,
        'owner' => 'plugins/comments',
        ...$attributes,
    ]))->setMeta('author_email', 'ada@example.com', 'plugins/comments');
}

test('users who cannot moderate comments cannot list them', function () {
    actingAs(User::factory()->create());

    get(route('dashboard.entries', 'comment'))->assertForbidden();
});

test('lists the pending and approved comments with their author and the entry they respond to', function () {
    guestComment(['name' => 'Ada', 'content' => 'Waiting']);
    guestComment(['name' => 'Bob', 'content' => 'Shown', 'status' => CommentStatus::Approved]);
    guestComment(['name' => 'Spammer', 'content' => 'Buy now', 'status' => CommentStatus::Spam]);
    guestComment(['name' => 'Gone', 'content' => 'Trashed', 'status' => EntryStatus::Trash]);

    get(route('dashboard.entries', 'comment'))->assertOk();

    commentsPage()
        ->assertSeeText(['Ada — Pending', 'ada@example.com', 'Waiting', 'Hello', 'Bob', 'Shown'])
        ->assertDontSeeText(['Buy now', 'Trashed'])
        ->set('tab', 'pending')
        ->assertSeeText('Waiting')
        ->assertDontSeeText(['Ada — Pending', 'Shown'])
        ->set('tab', 'spam')
        ->assertSeeText('Buy now')
        ->assertDontSeeText('Waiting');
});

test('approves, unapproves and marks comments as spam', function () {
    $comment = guestComment();

    commentsPage()
        ->call('runAction', 'approve', $comment->id)
        ->assertDispatched('toast', title: '1 comment approved.');
    expect($comment->fresh()->status)->toBe(CommentStatus::Approved);

    commentsPage()->call('runAction', 'unapprove', $comment->id);
    expect($comment->fresh()->status)->toBe(CommentStatus::Pending);

    commentsPage()->call('runAction', 'spam', $comment->id);
    expect($comment->fresh()->status)->toBe(CommentStatus::Spam);

    commentsPage()->set('tab', 'spam')->call('runAction', 'delete', $comment->id);
    expect(Comment::withAnyStatus()->find($comment->id))->toBeNull();
});

test('trashed comments are restored as pending', function () {
    $comment = guestComment(['status' => CommentStatus::Approved]);

    commentsPage()->call('runAction', 'trash', $comment->id);
    expect($comment->fresh()->trashed())->toBeTrue();

    commentsPage()->set('tab', 'trash')->call('runAction', 'restore', $comment->id);
    expect($comment->fresh()->status)->toBe(CommentStatus::Pending);
});

test('links to the comments from the dashboard menu, but not to adding one', function () {
    get(route('dashboard.home'))->assertSee(route('dashboard.entries', 'comment'));

    expect(AdminBar::tree()->firstWhere('key', 'new')['children']->pluck('title'))->not->toContain('Comment');
});

test('counts only the pending comments in the dashboard menu', function () {
    guestComment();
    guestComment();
    guestComment(['status' => CommentStatus::Approved]);
    guestComment(['status' => CommentStatus::Spam]);
    guestComment(['status' => EntryStatus::Trash]);

    expect(DashboardMenu::tree()->firstWhere('key', 'entries.comment')['badge'])->toBe(2);
});

test('updates the number of pending comments in the dashboard menu after moderating', function () {
    $comment = guestComment();
    guestComment();

    commentsPage()
        ->call('runAction', 'approve', $comment->id)
        ->assertDispatched('menu-badge', key: 'entries.comment', count: 1);
});

test('shows the discussion settings, with the moderation toggle', function () {
    actingAs(tap(User::factory()->create())->grantAbilities(['settings.manage']));

    get(route('dashboard.settings', 'discussion'))->assertOk()->assertSee('Comments must be approved');
});
