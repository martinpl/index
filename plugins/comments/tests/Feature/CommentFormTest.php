<?php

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

beforeEach(function (): void {
    Setting::set('active_plugins', ['comments'], 'core');
    Plugin::boot();
    EntryType::register('post', ['features' => ['comments']], 'core');
});

/**
 * A published post that may be commented on.
 */
function commentablePost(): Entry
{
    return Entry::factory()->published()->create(['type' => 'post', 'slug' => 'hello']);
}

function commentForm(Entry $entry): Testable
{
    return Livewire::test('comments::entry-comments', ['entry' => $entry]);
}

test('guests post comments awaiting moderation, leaving their email', function () {
    $post = commentablePost();

    commentForm($post)
        ->set(['name' => 'Ada', 'email' => 'ada@example.com', 'text' => 'Nice post'])
        ->call('post')
        ->assertHasNoErrors()
        ->assertSet('text', '')
        ->assertSee('Your comment is awaiting moderation.')
        ->assertDontSee('Nice post');

    $comment = Comment::withAnyStatus()->sole();
    expect($comment)->toMatchArray(['name' => 'Ada', 'content' => 'Nice post', 'parent_id' => $post->id, 'user_id' => null, 'status' => CommentStatus::Pending->value])
        ->and($comment->authorEmail())->toBe('ada@example.com');
});

test('users comment as themselves, approved right away when they moderate comments', function (array $abilities, string $status) {
    $post = commentablePost();
    $user = tap(User::factory()->create(['name' => 'Ada']))->grantAbilities($abilities);
    actingAs($user);

    commentForm($post)->set(['name' => 'Someone else', 'text' => 'Nice post'])->call('post')->assertHasNoErrors();

    expect(Comment::withAnyStatus()->sole())->toMatchArray(['name' => 'Ada', 'user_id' => $user->id, 'status' => $status]);
})->with([
    'moderators' => [['entries.manage'], 'approved'],
    'others' => [[], 'pending'],
]);

test('comments are approved right away when the site does not moderate them, showing among the others', function () {
    Setting::set('comments_moderation', false, 'plugins/comments');
    $post = commentablePost();

    commentForm($post)
        ->set(['name' => 'Ada', 'email' => 'ada@example.com', 'text' => 'Nice post'])
        ->call('post')
        ->assertSee(['1 comment', 'Nice post'])
        ->assertDontSee('Your comment is awaiting moderation.');

    expect(Comment::sole()->parent_id)->toBe($post->id);
});

test('validates the comment', function () {
    commentForm(commentablePost())
        ->set('email', 'not an email')
        ->call('post')
        ->assertHasErrors(['name' => 'required', 'email' => 'email', 'text' => 'required'])
        ->assertSee('The text field is required.');

    expect(Comment::withAnyStatus()->count())->toBe(0);
});

test('turns away bots filling in the hidden field', function () {
    commentForm(commentablePost())
        ->set(['name' => 'Bot', 'email' => 'bot@example.com', 'text' => 'Buy now', 'website' => 'https://spam.example'])
        ->call('post')
        ->assertHasErrors(['website' => 'prohibited']);

    expect(Comment::withAnyStatus()->count())->toBe(0);
});

test('entries that can no longer be commented on are not found', function (Closure $change) {
    $post = commentablePost();
    $form = commentForm($post)->set(['name' => 'Ada', 'email' => 'ada@example.com', 'text' => 'Nice post']);

    $change($post);

    $form->call('post')->assertNotFound();
    expect(Comment::withAnyStatus()->count())->toBe(0);
})->with([
    'its type without comments' => fn () => EntryType::removeFeature('post', 'comments'),
    'closed' => fn (Entry $post) => $post->setMeta('comments', 'closed', 'plugins/comments'),
    'not published' => fn (Entry $post) => $post->update(['status' => 'draft']),
]);

test('the editor closes and reopens the comments of an entry, storing nothing for open ones', function () {
    actingAs(tap(User::factory()->create())->grantAbilities(['entries.manage']));
    $post = commentablePost();

    $editor = Livewire::test('pages::dashboard.entry', ['type' => 'post', 'entry' => $post->id])->assertSet('values.comments', 'open')->assertSeeInOrder(['Comments', 'Open']);
    $editor->call('save')->assertHasNoErrors();
    expect($post->fresh()->hasMeta('comments'))->toBeFalse();

    $editor->set('values.comments', 'closed')->call('save')->assertHasNoErrors()->assertSet('values.comments', 'closed');
    expect($post->fresh()->getMeta('comments'))->toBe('closed');

    $editor->set('values.comments', 'open')->call('save')->assertHasNoErrors();
    expect($post->fresh()->hasMeta('comments'))->toBeFalse();
});

test('the editors of the entries of types without comments have no field closing them', function () {
    actingAs(tap(User::factory()->create())->grantAbilities(['entries.manage']));

    expect(Livewire::test('pages::dashboard.entry', ['type' => 'page'])->get('values'))->not->toHaveKey('comments');
});
