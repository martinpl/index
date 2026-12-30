<?php

use App\Entries\Layout;
use App\Entries\Section;
use App\Enums\EntryStatus;
use App\Enums\EntryStatusContract;
use App\Facades\Action;
use App\Facades\EntryType;
use App\Facades\Filter;
use App\Facades\Meta;
use App\Facades\TermType;
use App\Models\Entry;
use App\Models\Setting;
use App\Models\Site;
use App\Models\Term;
use App\Models\User;
use App\Schema\DateTime;
use App\Schema\Text;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\assertDatabaseMissing;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

class ApiNote extends Entry
{
    public static string $type = 'note';

    protected function casts(): array
    {
        return [...parent::casts(), 'content' => 'json'];
    }
}

class ApiReply extends Entry
{
    public static string $type = 'reply';

    protected function casts(): array
    {
        return [...parent::casts(), 'content' => 'json'];
    }

    public function contentRules(): array
    {
        return ['required', 'string', 'max:20'];
    }

    public function parentRules(): array
    {
        return ['required', 'integer'];
    }
}

enum ApiTicketStatus: string implements EntryStatusContract
{
    case Open = 'open';
    case Closed = 'closed';

    public function config(): array
    {
        return ['public' => $this === self::Open];
    }
}

class ApiTicket extends Entry
{
    public static string $type = 'ticket';

    public static function config(): array
    {
        return ['statuses' => ApiTicketStatus::class];
    }
}

beforeEach(function (): void {
    EntryType::register('post', [], 'core');
    TermType::register('category', ['entry_types' => ['post']], 'core');
    TermType::register('tag', ['entry_types' => ['post']], 'core');
});

function actingAsManager(): User
{
    return Sanctum::actingAs(tap(User::factory()->create())->grantAbilities(['entries.manage']));
}

test('lists the published entries of the type to users with a token, latest first', function () {
    Sanctum::actingAs(User::factory()->create());
    $older = Entry::factory()->published()->create(['type' => 'post', 'date' => now()->subDay()]);
    $newer = Entry::factory()->published()->create(['type' => 'post', 'content' => 'Hello there.']);
    Entry::factory()->create(['type' => 'post', 'status' => EntryStatus::Draft]);
    Entry::factory()->published()->create(['type' => 'page']);

    getJson(route('api.entries.index', 'post'))
        ->assertOk()
        ->assertJsonPath('data.*.id', [$newer->id, $older->id])
        ->assertJsonPath('data.0.content', $newer->content->toHtml())
        ->assertJsonPath('data.0.url', $newer->url())
        ->assertJsonMissingPath('data.0.path')
        ->assertJsonPath('meta.total', 2);
});

test('filters the entries by slug, parent and term', function () {
    Sanctum::actingAs(User::factory()->create());
    $parent = Entry::factory()->published()->create(['type' => 'post', 'slug' => 'news']);
    $child = Entry::factory()->published()->create(['type' => 'post', 'parent_id' => $parent->id]);
    $category = Term::factory()->create(['type' => 'category']);
    $categorized = Entry::factory()->published()->create(['type' => 'post']);
    $categorized->terms()->attach($category);

    getJson(route('api.entries.index', ['post', 'slug' => 'news']))->assertJsonPath('data.*.id', [$parent->id]);
    getJson(route('api.entries.index', ['post', 'parent' => $parent->id]))->assertJsonPath('data.*.id', [$child->id]);
    getJson(route('api.entries.index', ['post', 'term' => $category->id]))
        ->assertJsonPath('data.*.id', [$categorized->id])
        ->assertJsonPath('data.0.terms.0.slug', $category->slug);
});

test('shows a published entry with the HTML of its content, or its blocks when asked for', function () {
    Sanctum::actingAs(User::factory()->create());
    $entry = Entry::factory()->published()->create(['type' => 'post', 'content' => 'Hello there.']);
    $draft = Entry::factory()->create(['type' => 'post', 'status' => EntryStatus::Draft]);

    getJson(route('api.entries.show', ['post', $entry]))
        ->assertOk()
        ->assertJsonPath('data.name', $entry->name)
        ->assertJsonPath('data.content', $entry->content->toHtml());

    getJson(route('api.entries.show', ['post', $entry, 'content' => 'structure']))
        ->assertJsonPath('data.content.0.type', 'paragraph')
        ->assertJsonPath('data.content.0.data', ['text' => 'Hello there.']);
    getJson(route('api.entries.index', ['post', 'content' => 'structure']))->assertJsonPath('data.0.content.0.type', 'paragraph');
    getJson(route('api.entries.show', ['post', $entry, 'content' => 'raw']))->assertJsonValidationErrors('content');

    getJson(route('api.entries.show', ['post', $draft]))->assertNotFound();
    getJson(route('api.entries.show', ['page', $entry]))->assertNotFound();
});

test('hides unknown and internal entry types, and entries of other statuses, from users who may not manage them', function () {
    Sanctum::actingAs(User::factory()->create());
    Section::factory()->create();

    getJson(route('api.entries.index', 'missing'))->assertNotFound();
    getJson(route('api.entries.index', Section::$type))->assertNotFound();
    getJson(route('api.entries.index', ['post', 'status' => 'draft']))->assertUnprocessable()->assertJsonValidationErrors('status');
});

test('lists the entries of any status but trashed ones to users who may manage the type', function () {
    actingAsManager();
    $published = Entry::factory()->published()->create(['type' => 'post']);
    $draft = Entry::factory()->create(['type' => 'post', 'status' => EntryStatus::Draft, 'date' => now()->addMinute()]);
    $trashed = Entry::factory()->create(['type' => 'post', 'status' => EntryStatus::Trash]);
    $section = Section::factory()->create();

    getJson(route('api.entries.index', 'post'))->assertJsonPath('data.*.id', [$draft->id, $published->id]);
    getJson(route('api.entries.index', ['post', 'status' => 'trash']))->assertJsonPath('data.*.id', [$trashed->id]);
    getJson(route('api.entries.show', ['post', $draft]))->assertOk()->assertJsonPath('data.status', 'draft')->assertJsonPath('data.url', null);
    getJson(route('api.entries.index', Section::$type))
        ->assertJsonPath('data.*.id', [$section->id])
        ->assertJsonPath('data.0.url', null);
});

test('requires a valid token', function () {
    $entry = Entry::factory()->published()->create(['type' => 'post']);

    getJson(route('api.entries.index', 'post'))->assertUnauthorized();
    getJson(route('api.entries.show', ['post', $entry]))->assertUnauthorized();
    postJson(route('api.entries.store', 'post'), ['name' => 'Hello'])->assertUnauthorized();
    patchJson(route('api.entries.update', ['post', $entry]), ['name' => 'Hello'])->assertUnauthorized();
    deleteJson(route('api.entries.destroy', ['post', $entry]))->assertUnauthorized();
    postJson(route('api.entries.store', 'post'), ['name' => 'Hello'], ['Authorization' => 'Bearer 1|invalid'])->assertUnauthorized();

    assertDatabaseMissing('entries', ['name' => 'Hello']);
});

test('requires the ability of the entry type to add, update or delete entries', function () {
    EntryType::register('product', ['can' => 'entries.product.manage'], 'core');
    actingAsManager();
    $entry = Entry::factory()->create(['type' => 'product']);

    postJson(route('api.entries.store', 'product'), ['name' => 'Hello'])->assertForbidden();
    patchJson(route('api.entries.update', ['product', $entry]), ['name' => 'Hello'])->assertForbidden();
    deleteJson(route('api.entries.destroy', ['product', $entry]))->assertForbidden();
});

test('adds an entry with its blocks, terms and meta, authored by the user of the token', function () {
    $user = tap(User::factory()->create())->grantAbilities(['entries.manage']);
    $token = $user->createToken('test')->plainTextToken;
    $category = Term::factory()->create(['type' => 'category']);
    $other = User::factory()->create();

    $response = postJson(route('api.entries.store', 'post'), [
        'name' => 'Hello world',
        'status' => 'publish',
        'blocks' => [
            ['type' => 'heading', 'data' => ['text' => 'Welcome', 'level' => 'h2']],
            ['type' => 'paragraph', 'data' => ['text' => 'We build Index.']],
        ],
        'terms' => ['category' => [$category->id]],
        'meta' => ['excerpt' => 'A short summary.'],
        'user_id' => $other->id,
        'owner' => 'plugins/evil',
    ], ['Authorization' => "Bearer $token"]);

    $entry = Entry::whereType('post')->sole();

    $response->assertCreated()->assertJsonPath('data.order', 0)
        ->assertJsonPath('data.id', $entry->id)
        ->assertJsonPath('data.meta.excerpt', 'A short summary.');

    expect($entry)
        ->name->toBe('Hello world')
        ->slug->toBe('hello-world')
        ->user_id->toBe($user->id)
        ->owner->toBe('core')
        ->and($entry->content->map->type()->all())->toBe(['heading', 'paragraph'])
        ->and($entry->content->last()->data)->toBe(['text' => 'We build Index.'])
        ->and($entry->terms->modelKeys())->toBe([$category->id])
        ->and($entry->excerpt())->toBe('A short summary.');
});

test('validates the name, slug, status, blocks, terms and meta like the entry editor', function () {
    actingAsManager();
    Entry::factory()->create(['type' => 'post', 'slug' => 'taken']);
    $tag = Term::factory()->create(['type' => 'tag']);

    postJson(route('api.entries.store', 'post'), [
        'slug' => 'taken',
        'status' => 'trash',
        'blocks' => [
            ['type' => 'heading', 'data' => ['text' => str_repeat('a', 256)]],
            ['type' => 'content'],
            ['data' => []],
        ],
        'terms' => ['category' => [$tag->id], 'unknown' => [1]],
        'meta' => ['missing' => 'Unknown.'],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'name' => 'The title field is required.',
            'slug' => 'The slug has already been taken.',
            'status' => 'The selected status is invalid.',
            'blocks.0.data.text',
            'blocks.1.type' => 'The selected blocks.1.type is invalid.',
            'blocks.2.type' => 'The blocks.2.type field is required.',
            'terms',
            'terms.category.0' => 'The selected category is invalid.',
            'meta',
        ]);

    expect(Entry::withAnyStatus()->count())->toBe(1);
});

test('shows and updates only registered meta', function () {
    Meta::register('mood', ['schema' => fn (): array => [Text::make('mood')->rules('max:20')], 'location' => 'entry.post', 'position' => 50], 'plugins/moods');
    actingAsManager();
    $entry = Entry::factory()->published()->create(['type' => 'post']);
    $entry->setMeta('excerpt', 'A summary.', 'core');
    $entry->setMeta('secret', 'Hidden.', 'plugins/secrets');

    getJson(route('api.entries.show', ['post', $entry]))
        ->assertJsonPath('data.meta', ['thumbnail' => null, 'excerpt' => 'A summary.', 'layout' => null, 'mood' => null]);

    patchJson(route('api.entries.update', ['post', $entry]), ['meta' => ['mood' => str_repeat('a', 21)]])->assertJsonValidationErrors('meta.mood');
    patchJson(route('api.entries.update', ['post', $entry]), ['meta' => ['mood' => 'Happy', 'excerpt' => null]])
        ->assertOk()
        ->assertJsonPath('data.meta', ['thumbnail' => null, 'excerpt' => null, 'layout' => null, 'mood' => 'Happy']);

    expect($entry->meta()->pluck('owner', 'key')->all())->toHaveCount(2)->toMatchArray(['secret' => 'plugins/secrets', 'mood' => 'plugins/moods']);
});

test('takes and shows the dates of meta in UTC', function () {
    Setting::set('timezone', 'Europe/Warsaw', 'core');
    Meta::register('event', ['schema' => fn (): array => [DateTime::make('starts_at')], 'location' => 'entry.post'], 'plugins/events');
    actingAsManager();
    $entry = Entry::factory()->published()->create(['type' => 'post']);

    patchJson(route('api.entries.update', ['post', $entry]), ['meta' => ['starts_at' => '2026-07-01T10:20:00Z']])
        ->assertOk()
        ->assertJsonPath('data.meta.starts_at', '2026-07-01T10:20:00Z');
    getJson(route('api.entries.show', ['post', $entry]))->assertJsonPath('data.meta.starts_at', '2026-07-01T10:20:00Z');
});

test('updates the layout, storing nothing for the default one', function () {
    Layout::factory()->default()->create();
    $landing = Layout::factory()->create();
    actingAsManager();
    $entry = Entry::factory()->published()->create(['type' => 'post']);

    patchJson(route('api.entries.update', ['post', $entry]), ['meta' => ['layout' => 'missing']])->assertJsonValidationErrors('meta.layout');
    patchJson(route('api.entries.update', ['post', $entry]), ['meta' => ['layout' => $landing->slug]])->assertJsonPath('data.meta.layout', $landing->slug);
    patchJson(route('api.entries.update', ['post', $entry]), ['meta' => ['layout' => Layout::DEFAULT]])->assertJsonPath('data.meta.layout', Layout::DEFAULT);

    expect($entry->fresh()->hasMeta('layout'))->toBeFalse();
});

test('applies the rules plugins add through the entry rules filters', function () {
    actingAsManager();
    Filter::add('entry.post.rules', fn (array $rules): array => [...$rules, 'name' => [...$rules['name'], 'starts_with:Hello']]);

    postJson(route('api.entries.store', 'post'), ['name' => 'Goodbye'])
        ->assertJsonValidationErrors(['name' => 'The title field must start with one of the following: Hello.']);
});

test('updates only the given values of an entry', function () {
    actingAsManager();
    $entry = Entry::factory()->create(['type' => 'post', 'name' => 'Old', 'content' => 'Keep me.']);
    $category = Term::factory()->create(['type' => 'category']);
    $newCategory = Term::factory()->create(['type' => 'category']);
    $tag = Term::factory()->create(['type' => 'tag']);
    $entry->terms()->attach([$category->id, $tag->id]);
    $entry->setMeta('excerpt', 'Keep this too.', 'core');

    patchJson(route('api.entries.update', ['post', $entry]), ['name' => 'New', 'terms' => ['category' => [$newCategory->id]]])
        ->assertOk()
        ->assertJsonPath('data.name', 'New');

    $entry->refresh();

    expect($entry)
        ->name->toBe('New')
        ->status->toBe(EntryStatus::Draft)
        ->and($entry->content->sole()->data)->toBe(['text' => 'Keep me.'])
        ->and($entry->terms->modelKeys())->toEqualCanonicalizing([$newCategory->id, $tag->id])
        ->and($entry->excerpt())->toBe('Keep this too.');
});

test('leaves out the entry types not in the API', function () {
    EntryType::register('note', ['api' => false], 'core');
    actingAsManager();
    $note = Entry::factory()->published()->create(['type' => 'note']);

    getJson(route('api.entries.index', 'note'))->assertNotFound();
    getJson(route('api.entries.show', ['note', $note]))->assertNotFound();
    postJson(route('api.entries.store', 'note'), ['name' => 'Hello'])->assertNotFound();
    patchJson(route('api.entries.update', ['note', $note]), ['name' => 'Hello'])->assertNotFound();
    deleteJson(route('api.entries.destroy', ['note', $note]))->assertNotFound();

    assertDatabaseHas('entries', ['id' => $note->id, 'name' => $note->name]);
});

test('moves an entry to the trash, then deletes it permanently', function () {
    actingAsManager();
    $entry = Entry::factory()->published()->create(['type' => 'post']);
    $other = Entry::factory()->published()->create(['type' => 'post']);

    deleteJson(route('api.entries.destroy', ['post', $entry]))->assertOk()->assertJsonPath('data.status', 'trash');
    assertDatabaseHas('entries', ['id' => $entry->id, 'status' => 'trash']);

    deleteJson(route('api.entries.destroy', ['post', $entry]))->assertNoContent();
    deleteJson(route('api.entries.destroy', ['post', $other, 'force' => true]))->assertNoContent();

    assertDatabaseMissing('entries', ['id' => $entry->id]);
    assertDatabaseMissing('entries', ['id' => $other->id]);
});

test('serves the entries of the requested site, accepting only the tokens of its users', function () {
    Entry::factory()->published()->create(['type' => 'post']);

    Site::create(['domain' => 'blog.example.com'])->makeCurrent();
    $blogEntry = Entry::factory()->published()->create(['type' => 'post']);
    $token = tap(User::factory()->create())->grantAbilities(['entries.manage'])->createToken('blog')->plainTextToken;

    // Requested on the main site first, as the token guard keeps the user it authenticates while the app serves the test's requests.
    postJson('http://localhost/api/entries/post', ['name' => 'Main post'], ['Authorization' => "Bearer $token"])->assertUnauthorized();
    getJson('http://localhost/api/entries/post', ['Authorization' => "Bearer $token"])->assertUnauthorized();
    getJson('http://blog.example.com/api/entries/post', ['Authorization' => "Bearer $token"])->assertJsonPath('data.*.id', [$blogEntry->id]);
    postJson('http://blog.example.com/api/entries/post', ['name' => 'Blog post'], ['Authorization' => "Bearer $token"])->assertCreated();
});

test('gives the content as it is stored, but takes no blocks, for entry types whose content is not made of blocks', function () {
    EntryType::register(ApiNote::class, [], 'plugins/notes');
    actingAsManager();
    $note = ApiNote::create(['type' => 'note', 'status' => EntryStatus::Publish, 'name' => 'Note', 'content' => ['text' => 'Keep me.'], 'owner' => 'plugins/notes']);

    getJson(route('api.entries.show', ['note', $note]))->assertOk()->assertJsonPath('data.content', ['text' => 'Keep me.']);
    patchJson(route('api.entries.update', ['note', $note]), ['blocks' => []])->assertJsonValidationErrors(['blocks' => 'must be missing']);
    patchJson(route('api.entries.update', ['note', $note]), ['content' => ['text' => 'Changed.']])->assertOk();

    expect($note->fresh()->content)->toBe(['text' => 'Keep me.']);
});

test('validates and saves the content and parent by the rules of the model', function () {
    EntryType::register(ApiReply::class, [], 'plugins/replies');
    actingAsManager();
    [$first, $second] = Entry::factory()->published()->count(2)->create(['type' => 'post']);

    postJson(route('api.entries.store', 'reply'), ['name' => 'Ada'])->assertJsonValidationErrors(['content', 'parent_id']);
    $id = postJson(route('api.entries.store', 'reply'), ['name' => 'Ada', 'content' => 'Hello.', 'parent_id' => $first->id])
        ->assertCreated()
        ->assertJsonPath('data.content', 'Hello.')
        ->json('data.id');

    patchJson(route('api.entries.update', ['reply', $id]), ['content' => ''])->assertJsonValidationErrors('content')->assertJsonMissingValidationErrors('parent_id');
    patchJson(route('api.entries.update', ['reply', $id]), ['parent_id' => $second->id])
        ->assertOk()
        ->assertJsonPath('data.content', 'Hello.')
        ->assertJsonPath('data.parent_id', $second->id);
});

test('passes custom fields allowed by plugin rules to the saved action', function () {
    actingAsManager();
    Filter::add('entry.post.rules', fn (array $rules): array => [...$rules, 'color' => ['required', 'string']]);
    $saved = [];
    Action::add('entry.post.saved', function (Entry $post, array $values) use (&$saved): void {
        $saved = [$post->id, $values['color']];
    });

    $id = postJson(route('api.entries.store', 'post'), ['name' => 'Post', 'color' => 'red'])->assertCreated()->json('data.id');

    expect($saved)->toBe([$id, 'red']);
});

test('sets and filters by the statuses of the entry type', function () {
    EntryType::register(ApiTicket::class, [], 'plugins/tickets');
    actingAsManager();

    postJson(route('api.entries.store', 'ticket'), ['name' => 'Bug', 'status' => 'draft'])->assertJsonValidationErrors('status');
    $id = postJson(route('api.entries.store', 'ticket'), ['name' => 'Bug', 'status' => 'open'])->assertCreated()->json('data.id');
    patchJson(route('api.entries.update', ['ticket', $id]), ['status' => 'closed'])->assertOk()->assertJsonPath('data.status', 'closed');

    getJson(route('api.entries.index', ['ticket', 'status' => 'closed']))->assertJsonPath('data.*.id', [$id]);
    getJson(route('api.entries.index', ['ticket', 'status' => 'publish']))->assertJsonValidationErrors('status');
});

test('keeps internal entries internal, even when given an empty status', function () {
    actingAsManager();
    $section = Section::factory()->create();

    patchJson(route('api.entries.update', [Section::$type, $section]), ['status' => ''])
        ->assertJsonValidationErrors(['status' => 'must be missing']);

    expect($section->fresh()->status)->toBe(EntryStatus::Internal);
});
