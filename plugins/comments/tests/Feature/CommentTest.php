<?php

use App\Facades\EntryFeature;
use App\Facades\EntryType;
use App\Facades\Plugin;
use App\Models\Entry;
use App\Models\Setting;
use App\Models\User;
use Comments\Entries\Comment;
use Comments\Enums\CommentStatus;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

beforeEach(function (): void {
    Setting::set('active_plugins', ['comments'], 'core');
    Setting::set('active_theme', 'howdy', 'core');
    Plugin::boot();
    EntryType::register('post', ['features' => ['comments']], 'core');
});

test('adds the comments feature, off by default, and comments as internal entries without features', function () {
    expect(EntryFeature::get('comments'))->toMatchArray(['owner' => 'plugins/comments'])
        ->and(EntryType::hasFeature('page', 'comments'))->toBeFalse()
        ->and(EntryType::get('comment'))->toMatchArray(['model' => Comment::class, 'owner' => 'plugins/comments'])
        ->and(EntryType::withoutInternal()->has('comment'))->toBeFalse()
        ->and(EntryType::features('comment'))->toBe([]);
});

test('comments are pending until approved, and only approved ones are found', function () {
    $post = Entry::factory()->published()->create(['type' => 'post']);
    $pending = Comment::create(['name' => 'Ada', 'content' => 'Hello', 'parent_id' => $post->id, 'owner' => 'plugins/comments']);
    $approved = Comment::create(['name' => 'Bob', 'content' => 'Hi', 'parent_id' => $post->id, 'owner' => 'plugins/comments', 'status' => CommentStatus::Approved]);

    expect($pending->status)->toBe(CommentStatus::Pending)
        ->and(Comment::pluck('id')->all())->toBe([$approved->id])
        ->and($approved->url())->toBe($post->url()."#comment-$approved->id")
        ->and($pending->url())->toBeNull();
});

test('comments are not served as pages, whatever their status', function () {
    $post = Entry::factory()->published()->create(['type' => 'post']);
    $comment = Comment::create(['name' => 'Ada', 'content' => 'Hello', 'parent_id' => $post->id, 'owner' => 'plugins/comments', 'status' => CommentStatus::Approved]);

    get("/comments/$comment->slug")->assertNotFound();
});

test('comments of the same author get slugs of their own', function () {
    $post = Entry::factory()->published()->create(['type' => 'post']);
    $first = Comment::create(['name' => 'Ada', 'content' => 'Hello', 'parent_id' => $post->id, 'owner' => 'plugins/comments']);
    $second = Comment::create(['name' => 'Ada', 'content' => 'Again', 'parent_id' => $post->id, 'owner' => 'plugins/comments']);

    expect($first->slug)->not->toBe($second->slug)
        ->and($first->slug)->not->toStartWith('ada');
});

test('gives the comments of an entry in the JSON API to their moderators, with their text and the email of their author', function () {
    $post = Entry::factory()->published()->create(['type' => 'post']);
    $comment = Comment::create(['name' => 'Ada', 'content' => 'Hello', 'parent_id' => $post->id, 'owner' => 'plugins/comments']);
    $comment->setMeta('author_email', 'ada@example.com', 'plugins/comments');
    Comment::create(['name' => 'Bob', 'content' => 'Elsewhere', 'parent_id' => Entry::factory()->published()->create(['type' => 'post'])->id, 'owner' => 'plugins/comments']);

    Sanctum::actingAs(User::factory()->create());
    getJson(route('api.entries.index', ['comment', 'parent' => $post->id]))->assertNotFound();

    Sanctum::actingAs(tap(User::factory()->create())->grantAbilities(['entries.manage']));
    getJson(route('api.entries.index', ['comment', 'parent' => $post->id]))->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.content', 'Hello')
        ->assertJsonPath('data.0.meta.author_email', 'ada@example.com');
});

test('lets moderators add, approve and filter comments in the JSON API', function () {
    $post = Entry::factory()->published()->create(['type' => 'post']);
    Sanctum::actingAs(tap(User::factory()->create())->grantAbilities(['entries.manage']));

    $id = postJson(route('api.entries.store', 'comment'), ['name' => 'Ada', 'content' => 'Hello', 'parent_id' => $post->id, 'meta' => ['author_email' => 'ada@example.com']])
        ->assertCreated()
        ->assertJsonPath('data.status', CommentStatus::Pending)
        ->assertJsonPath('data.content', 'Hello')
        ->assertJsonPath('data.parent_id', $post->id)
        ->assertJsonPath('data.meta.author_email', 'ada@example.com')
        ->json('data.id');

    getJson(route('api.entries.index', ['comment', 'status' => CommentStatus::Pending]))->assertJsonPath('data.*.id', [$id]);
    patchJson(route('api.entries.update', ['comment', $id]), ['status' => CommentStatus::Approved])->assertOk();

    expect(Comment::pluck('id')->all())->toBe([$id]);
    getJson(route('api.entries.index', ['comment', 'status' => 'publish']))->assertJsonValidationErrors('status');
});

test('validates the comments added in the JSON API, on entries that may be commented on', function () {
    $page = Entry::factory()->published()->create(['type' => 'page']);
    Sanctum::actingAs(tap(User::factory()->create())->grantAbilities(['entries.manage']));

    postJson(route('api.entries.store', 'comment'), ['name' => 'Ada', 'parent_id' => $page->id, 'meta' => ['author_email' => 'not an email'], 'status' => 'publish'])
        ->assertJsonValidationErrors(['content', 'parent_id', 'meta.author_email', 'status']);

    expect(Comment::withAnyStatus()->count())->toBe(0);
});
