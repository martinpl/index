<?php

use App\Entries\Layout;
use App\Facades\EntryType;
use App\Facades\Plugin;
use App\Models\Entry;
use App\Models\Setting;
use App\Models\User;
use Comments\Entries\Comment;
use Comments\Enums\CommentStatus;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(function (): void {
    Setting::set('active_plugins', ['comments'], 'core');
    Setting::set('active_theme', 'howdy', 'core');
    Plugin::boot();
    EntryType::register('post', ['features' => ['comments']], 'core');
    Layout::factory()->default()->create(['content' => [['type' => 'content'], ['type' => 'comments']]]);
});

/**
 * A comment on the entry, approved unless told otherwise.
 *
 * @param  array<string, mixed>  $attributes
 */
function commentOn(Entry $entry, array $attributes = []): Comment
{
    return Comment::create([
        'name' => 'Ada',
        'content' => 'Nice post',
        'parent_id' => $entry->id,
        'status' => CommentStatus::Approved,
        'owner' => 'plugins/comments',
        ...$attributes,
    ]);
}

test('shows the approved comments of the entry, oldest first, and the form commenting on it', function () {
    $post = Entry::factory()->published()->create(['type' => 'post']);
    $first = commentOn($post, ['name' => 'Ada', 'content' => 'First!', 'date' => '2026-12-01 10:00:00']);
    commentOn($post, ['name' => 'Bob', 'content' => 'Second', 'date' => '2026-12-02 10:00:00']);
    commentOn($post, ['name' => 'Eve', 'content' => 'Waiting', 'status' => CommentStatus::Pending]);
    commentOn(Entry::factory()->published()->create(['type' => 'post']), ['content' => 'Elsewhere']);

    get($post->url())->assertOk()
        ->assertSeeInOrder(['2 comments', "id=\"comment-$first->id\"", 'Ada', 'First!', 'Bob', 'Second', 'Leave a comment'], false)
        ->assertSee('wire:submit="post"', false)
        ->assertDontSee(['Waiting', 'Elsewhere']);
});

test('escapes the names and text of the comments, keeping their line breaks', function () {
    $post = Entry::factory()->published()->create(['type' => 'post']);
    commentOn($post, ['name' => '<b>Ada</b>', 'content' => "<script>alert(1)</script>\nBye"]);

    get($post->url())->assertOk()
        ->assertSee('&lt;b&gt;Ada&lt;/b&gt;', false)
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;<br />', false)
        ->assertDontSee('<script>alert(1)</script>', false);
});

test('shows nothing for the entries of the types without comments', function () {
    $page = Entry::factory()->published()->create(['type' => 'page']);

    get($page->url())->assertOk()->assertDontSee('Leave a comment');
});

test('asks guests for their name and email, while users comment as themselves', function () {
    $post = Entry::factory()->published()->create(['type' => 'post']);

    get($post->url())->assertSee(['name="name"', 'name="email"'], false);

    actingAs(User::factory()->create(['name' => 'Ada']));

    get($post->url())->assertSee('Commenting as Ada.')->assertDontSee(['name="name"', 'name="email"'], false);
});

test('renders the comments with the attributes of the block, and the scripts of Livewire for guests', function () {
    Layout::query()->update(['content' => [['type' => 'content'], ['type' => 'comments', 'attributes' => ['class' => 'discussion']]]]);
    $post = Entry::factory()->published()->create(['type' => 'post']);

    get($post->url())->assertOk()
        ->assertSee('id="comments" class="block-comments canvas-spacing canvas-container discussion"', false)
        ->assertSee('wire:snapshot', false)
        ->assertSee('livewire.js', false);
});

test('closed entries keep showing their comments without the form, and nothing when they have none', function () {
    $post = Entry::factory()->published()->create(['type' => 'post']);
    $post->setMeta('comments', 'closed', 'plugins/comments');

    get($post->url())->assertOk()->assertDontSee(['id="comments"', 'Comments are closed.'], false);

    commentOn($post, ['content' => 'First!']);

    get($post->url())->assertOk()->assertSee(['First!', 'Comments are closed.'])->assertDontSee('Leave a comment');
});
