<?php

use App\Blocks\Block;
use App\Blocks\Heading;
use App\Blocks\Missing;
use App\Blocks\Paragraph;
use App\Entries\File;
use App\Entries\Layout;
use App\Enums\EntryStatus;
use App\Facades\EntryType;
use App\Facades\Filter;
use App\Facades\Meta;
use App\Facades\TermType;
use App\Models\Entry;
use App\Models\Setting;
use App\Models\Term;
use App\Models\User;
use App\Schema\DateTime;
use App\Schema\Text;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(function () {
    actingAs(tap(User::factory()->create())->grantAbilities(['entries.manage']));
});

function entryEditor(?Entry $entry = null): Testable
{
    return Livewire::test('pages::dashboard.entry', ['type' => $entry->type ?? 'page', 'entry' => $entry?->id]);
}

test('users without the ability of the entry type cannot open the editor', function () {
    EntryType::register('product', ['can' => 'entries.product.manage'], 'core');
    $entry = Entry::factory()->create(['type' => 'product']);

    get(route('dashboard.entries.create', 'product'))->assertForbidden();
    get(route('dashboard.entries.edit', ['product', $entry]))->assertForbidden();
});

test('unknown entry types and entries of another type are not found', function () {
    $post = Entry::factory()->create(['type' => 'post']);

    get(route('dashboard.entries.create', 'missing'))->assertNotFound();
    get(route('dashboard.entries.edit', ['page', $post]))->assertNotFound();
});

test('entries of a type without an editor are neither added nor edited in the dashboard', function () {
    EntryType::register('review', ['editor' => null], 'core');
    $review = Entry::factory()->create(['type' => 'review']);

    expect($review->editUrl())->toBeNull();
    get(route('dashboard.entries.create', 'review'))->assertNotFound();
    get(route('dashboard.entries.edit', ['review', $review]))->assertNotFound();
});

test('adds an entry with blocks and goes on to edit it', function () {
    $user = auth()->user();

    $editor = entryEditor()
        ->set('name', 'About us')
        ->call('addBlock', 'paragraph')
        ->call('addBlock', 'heading', 0);

    $editor->set('blocks.0.data.text', 'Who we are')
        ->set('blocks.1.data.text', 'We build Index.')
        ->call('save')
        ->assertHasNoErrors();

    $entry = Entry::withAnyStatus()->whereType('page')->sole();

    $editor->assertRedirect(route('dashboard.entries.edit', ['page', $entry]));

    expect($entry->only(['name', 'slug', 'status', 'user_id', 'owner']))->toBe([
        'name' => 'About us',
        'slug' => 'about-us',
        'status' => EntryStatus::Draft,
        'user_id' => $user->id,
        'owner' => 'core',
    ])->and($entry->content->map(fn (Block $block): array => [$block->type(), $block->data])->all())->toBe([
        ['heading', ['text' => 'Who we are', 'level' => 'h2']],
        ['paragraph', ['text' => 'We build Index.']],
    ]);
});

test('edits the blocks of a draft entry', function () {
    $entry = Entry::factory()->create(['type' => 'page', 'content' => [
        new Heading(['text' => 'Title'], 'heading'),
        new Paragraph(['text' => 'First'], 'first'),
        new Paragraph(['text' => 'Second'], 'second'),
    ]]);

    get(route('dashboard.entries.edit', ['page', $entry]))
        ->assertOk()
        ->assertSeeInOrder(['Structure', 'Heading', 'Paragraph', '<h2 class="block-heading canvas-spacing canvas-container">Title</h2>', '<p class="block-paragraph canvas-spacing canvas-container">First</p>'], false)
        ->assertSee("addBlock('image', null)", false)
        ->assertDontSee('@js(', false);

    $editor = entryEditor($entry)
        ->assertSet('name', $entry->name)
        ->assertSee('Title')
        ->call('moveBlock', 'second', 0)
        ->call('duplicateBlock', 'first')
        ->call('removeBlock', 'heading')
        ->set('values.status', EntryStatus::Publish)
        ->call('save')
        ->assertHasNoErrors();

    $content = $entry->fresh()->content;

    expect($content->map->type()->all())->toBe(['paragraph', 'paragraph', 'paragraph'])
        ->and($content->pluck('data.text')->all())->toBe(['Second', 'First', 'First'])
        ->and($content->pluck('id')->unique())->toHaveCount(3)
        ->and($entry->fresh()->status)->toBe(EntryStatus::Publish);

    $editor->assertSet('blocks', $content->map->toArray()->all());
});

test('keeps blocks of unregistered types when saving', function () {
    $entry = Entry::factory()->create(['type' => 'page', 'content' => [['id' => 'gallery', 'type' => 'gallery', 'data' => ['images' => [1]]]]]);

    entryEditor($entry)
        ->assertSee('The gallery block type is not available')
        ->call('save')
        ->assertHasNoErrors();

    expect($entry->fresh()->content->first())->toBeInstanceOf(Missing::class)
        ->and($entry->fresh()->content->first()->toArray())->toBe(['id' => 'gallery', 'type' => 'gallery', 'data' => ['images' => [1]], 'attributes' => ['id' => null, 'class' => null]]);
});

test('validates the title and the fields of the blocks, selecting the first invalid block', function () {
    $editor = entryEditor()
        ->call('addBlock', 'paragraph')
        ->call('addBlock', 'image')
        ->call('addBlock', 'heading');

    $editor->set('values.slug', 'Not a slug')
        ->set('blocks.0.attributes.id', '1st paragraph')
        ->call('save')
        ->assertHasErrors([
            'name' => 'The title field is required.',
            'values.slug',
            'blocks.0.attributes.id' => 'The html id field format is invalid.',
            'blocks.1.data.file' => 'The image field is required.',
        ])
        ->assertHasNoErrors(['blocks.0.data.text', 'blocks.2.data.text'])
        ->assertSet('selectedBlock', $editor->get('blocks.0.id'));

    expect(Entry::withAnyStatus()->count())->toBe(0);
});

test('stays on the selected block when it is invalid, and leaves the blocks when only the entry is invalid', function () {
    $editor = entryEditor()
        ->set('name', 'About')
        ->call('addBlock', 'image')
        ->call('addBlock', 'image');

    $editor->call('save')->assertSet('selectedBlock', $editor->get('blocks.1.id'));

    $editor->set('blocks.0.data.file', File::factory()->create()->id)
        ->set('blocks.1.data.file', File::factory()->create()->id)
        ->set('values.slug', 'Not a slug')
        ->call('save')
        ->assertHasErrors('values.slug')
        ->assertSet('selectedBlock', null);
});

test('selects added and duplicated blocks, and leaves removed ones', function () {
    $editor = entryEditor()->call('addBlock', 'paragraph');
    $first = $editor->get('blocks.0.id');

    $editor->assertSet('selectedBlock', $first)
        ->call('duplicateBlock', $first)
        ->assertSet('selectedBlock', $editor->get('blocks.1.id'))
        ->call('selectBlock', $first)
        ->assertSet('selectedBlock', $first)
        ->assertSee('Advanced')
        ->call('removeBlock', $first)
        ->assertSet('selectedBlock', null)
        ->call('selectBlock', 'missing')
        ->assertNotFound();
});

test('stores the HTML ID and CSS classes of blocks as their attributes', function () {
    entryEditor()
        ->set('name', 'About')
        ->call('addBlock', 'paragraph')
        ->set('blocks.0.attributes.id', 'team')
        ->set('blocks.0.attributes.class', 'lead')
        ->call('save')
        ->assertHasNoErrors();

    $block = Entry::withAnyStatus()->sole()->content->first();

    expect($block->attributes)->toBe(['id' => 'team', 'class' => 'lead']);
});

test('opens the advanced box of the selected block only when its attributes are set or invalid', function () {
    $isAdvancedOpen = fn (Testable $editor): bool => (bool) preg_match('/x-data="\{ open: true \}"[^>]*wire:key="settings-[^"]+-advanced"/', $editor->html());

    $editor = entryEditor()->call('addBlock', 'paragraph');
    expect($isAdvancedOpen($editor))->toBeFalse();

    $editor->set('blocks.0.attributes.class', 'lead');
    expect($isAdvancedOpen($editor))->toBeTrue();

    $editor->set('blocks.0.attributes.class', '')->set('blocks.0.attributes.id', '1team')->call('save')->assertHasErrors('blocks.0.attributes.id');
    expect($isAdvancedOpen($editor))->toBeTrue();
});

test('cannot add blocks of unregistered types', function () {
    entryEditor()->call('addBlock', 'gallery')->assertNotFound();
});

test('shows a box of terms for each term type of the entry type, nesting child terms under their parents', function () {
    TermType::register('category', ['entry_types' => ['page'], 'hierarchical' => true], 'core');
    TermType::register('genre', ['entry_types' => ['book']], 'core');
    $news = Term::factory()->create(['name' => 'News']);
    Term::factory()->create(['name' => 'Local', 'parent_id' => $news->id]);
    Term::factory()->create(['name' => 'Archive']);

    entryEditor()
        ->assertSeeInOrder(['Categories', 'Archive', 'News', 'padding-left: 1.25rem', 'Local'], false)
        ->assertDontSee('Genres');
});

test('saves the chosen terms, keeping terms of types the editor does not show', function () {
    TermType::register('category', ['entry_types' => ['page']], 'core');
    [$news, $events, $sports] = Term::factory()->count(3)->create();
    $tag = Term::factory()->create(['type' => 'tag']);
    $entry = Entry::factory()->create(['type' => 'page']);
    $entry->terms()->attach([$news->id, $tag->id]);

    entryEditor($entry)
        ->assertSet('terms', ['category' => [(string) $news->id]])
        ->set('terms.category', [(string) $events->id, (string) $sports->id])
        ->call('save')
        ->assertHasNoErrors();

    expect($entry->terms()->pluck('id')->sort()->values()->all())->toBe([$events->id, $sports->id, $tag->id]);
});

test('rejects terms of another term type', function () {
    TermType::register('category', ['entry_types' => ['page']], 'core');
    $tag = Term::factory()->create(['type' => 'tag']);

    entryEditor()
        ->set('name', 'About us')
        ->set('terms.category', [(string) $tag->id])
        ->call('save')
        ->assertHasErrors('terms.category.0');

    expect(Entry::withAnyStatus()->count())->toBe(0);
});

test('plugins add validation rules to the entries of every type, and then of a single type', function () {
    Filter::add('entry.rules', fn (array $rules): array => [...$rules, 'name' => [...$rules['name'], 'min:3']]);
    Filter::add('entry.page.rules', fn (array $rules): array => [...$rules, 'name' => [...$rules['name'], 'starts_with:Our']]);

    entryEditor()->set('name', 'Us')->call('save')->assertHasErrors(['name' => ['min', 'starts_with']]);
    entryEditor()->set('name', 'About us')->call('save')->assertHasErrors(['name' => 'starts_with']);
    entryEditor()->set('name', 'Our team')->call('save')->assertHasNoErrors();

    expect(Entry::withAnyStatus()->whereType('page')->pluck('name')->all())->toBe(['Our team']);
});

test('does not start a new entry for users who may not edit the entries', function () {
    $started = false;
    Filter::add('entry.new', function (Entry $entry) use (&$started): Entry {
        $started = true;

        return $entry;
    });
    actingAs(User::factory()->create());

    get(route('dashboard.entries.create', 'page'))->assertForbidden();

    expect($started)->toBeFalse();
});

test('saves the chosen thumbnail and the written excerpt, forgetting them once cleared', function () {
    $image = File::factory()->create();
    $entry = Entry::factory()->create(['type' => 'page']);

    $editor = entryEditor($entry)
        ->set('values.thumbnail', $image->id)
        ->set('values.excerpt', 'Who we are, in short.')
        ->call('save')
        ->assertHasNoErrors();

    expect($entry->fresh()->getMeta('thumbnail'))->toBe($image->id)
        ->and($entry->fresh()->getMeta('excerpt'))->toBe('Who we are, in short.');
    entryEditor($entry)->assertSet('values.thumbnail', $image->id)->assertSet('values.excerpt', 'Who we are, in short.');

    $editor->set('values.thumbnail', null)->set('values.excerpt', '')->call('save')->assertHasNoErrors();

    expect($entry->fresh()->hasMeta('thumbnail'))->toBeFalse()
        ->and($entry->fresh()->hasMeta('excerpt'))->toBeFalse();
});

test('rejects a thumbnail that is not an image and an excerpt that is too long', function () {
    $document = File::factory()->document()->create();

    entryEditor()
        ->set('name', 'About us')
        ->set('values.thumbnail', $document->id)
        ->set('values.excerpt', str_repeat('a', 1001))
        ->call('save')
        ->assertHasErrors([
            'values.thumbnail' => 'The selected thumbnail is invalid.',
            'values.excerpt' => 'The excerpt field must not be greater than 1000 characters.',
        ]);

    expect(Entry::withAnyStatus()->whereType('page')->exists())->toBeFalse();
});

test('shows the thumbnail and excerpt fields only in the editors of entries served on the site', function () {
    auth()->user()->grantAbilities(['themes.manage']);

    entryEditor()->assertSee(['Thumbnail', 'Excerpt']);
    Livewire::test('pages::dashboard.entry', ['type' => 'layout'])->assertDontSee(['Thumbnail', 'Excerpt']);
});

test('lists the fields opening in popovers with their values, or what stands for none', function () {
    Meta::register('mood', ['schema' => fn (): array => [Text::make('mood')->popover()], 'location' => 'entry.page'], 'plugins/moods');
    $value = fn (Testable $editor, string $field): string => preg_match('/id="values-'.$field.'-popover-value".*?>([^<]*)<\/span>/s', $editor->html(), $matches) ? trim($matches[1]) : '';
    $entry = Entry::factory()->create(['type' => 'page', 'slug' => 'about']);

    $editor = entryEditor($entry);

    expect(array_map(fn (string $field): string => $value($editor, $field), ['status', 'slug', 'role', 'layout', 'mood']))
        ->toBe(['Draft', 'about', 'None', 'Default', 'None']);

    $editor->set('values.status', 'publish')->set('values.role', 'home')->set('values.mood', 'Calm');

    expect(array_map(fn (string $field): string => $value($editor, $field), ['status', 'role', 'mood']))
        ->toBe(['Published', 'Home page', 'Calm']);
});

test('shows the errors of a field opening in a popover without opening it', function () {
    $errorOutsidePopover = fn (Testable $editor): bool => str_contains(
        preg_replace('/<template x-teleport.*?<\/template>/s', '', $editor->html()),
        'The slug field must be lowercase.',
    );
    $editor = entryEditor()->set('name', 'About')->set('values.slug', 'About');

    expect($errorOutsidePopover($editor))->toBeFalse();

    $editor->call('save')->assertHasErrors('values.slug');

    expect($errorOutsidePopover($editor))->toBeTrue();
});

test('saves the date in UTC, chosen and shown in the timezone of the site', function () {
    Setting::set('timezone', 'Europe/Warsaw', 'core');
    $entry = Entry::factory()->create(['type' => 'page']);
    $entry->forceFill(['date' => '2026-07-01 10:20:30'])->save();

    $editor = entryEditor($entry)->assertSet('values.date', '2026-07-01T12:20:30')->assertSee('2026-07-01 12:20')->call('save')->assertHasNoErrors();
    expect($entry->fresh()->date->toDateTimeString())->toBe('2026-07-01 10:20:30');

    $editor->set('values.date', '2026-01-05T08:00')->assertSee('2026-01-05 08:00')->call('save')->assertHasNoErrors();
    expect($entry->fresh()->date->toDateTimeString())->toBe('2026-01-05 07:00:00');

    $editor->set('values.date', '')->call('save')->assertHasNoErrors()->assertSet('values.date', '2026-01-05T08:00:00');
    $editor->set('values.date', 'soon')->call('save')->assertHasErrors(['values.date' => 'date']);
});

test('stores the dates of meta in UTC, chosen and shown in the timezone of the site', function () {
    Setting::set('timezone', 'Europe/Warsaw', 'core');
    Meta::register('event', ['schema' => fn (): array => [DateTime::make('starts_at')->popover()], 'location' => 'entry.page'], 'plugins/events');
    $entry = Entry::factory()->create(['type' => 'page']);

    entryEditor($entry)->set('values.starts_at', '2026-07-01T12:20')->call('save')->assertHasNoErrors()->assertSet('values.starts_at', '2026-07-01T12:20:00');
    expect($entry->fresh()->getMeta('starts_at'))->toBe('2026-07-01T10:20:00Z');

    entryEditor($entry)->assertSet('values.starts_at', '2026-07-01T12:20:00')->assertSee('2026-07-01 12:20')->call('save')->assertHasNoErrors();
    expect($entry->fresh()->getMeta('starts_at'))->toBe('2026-07-01T10:20:00Z');
});

test('adds an entry by the current user and at the current time unless others are chosen', function () {
    $this->freezeSecond();
    $author = User::factory()->create();

    entryEditor()->assertSet('values.user_id', (string) auth()->id())->set('name', 'Mine')->call('save')->assertHasNoErrors();
    entryEditor()->set('name', 'Theirs')->set('values.user_id', (string) $author->id)->set('values.date', '2026-01-05T08:00')->call('save')->assertHasNoErrors();

    $mine = Entry::withAnyStatus()->where('name', 'Mine')->sole();
    $theirs = Entry::withAnyStatus()->where('name', 'Theirs')->sole();

    expect($mine->user_id)->toBe(auth()->id())
        ->and($mine->date->equalTo(now()))->toBeTrue()
        ->and($theirs->user_id)->toBe($author->id)
        ->and($theirs->date->toDateTimeString())->toBe('2026-01-05 08:00:00');
});

test('rejects an author that does not exist, and none unless the author was deleted', function () {
    $entry = Entry::factory()->create(['type' => 'page', 'user_id' => auth()->id()]);

    entryEditor($entry)
        ->set('values.user_id', '999')->call('save')->assertHasErrors(['values.user_id' => 'in'])
        ->set('values.user_id', '')->call('save')->assertHasErrors(['values.user_id' => 'required']);

    expect($entry->fresh()->user_id)->toBe(auth()->id());
    entryEditor(Entry::factory()->create(['type' => 'page', 'user_id' => null]))->call('save')->assertHasNoErrors();
});

test('puts a page under another one, but not under itself or the pages under it', function () {
    [$page, $child, $company] = Entry::factory()->count(3)->create(['type' => 'page']);
    $grandchild = Entry::factory()->create(['type' => 'page', 'status' => EntryStatus::Trash, 'parent_id' => $child->id]);
    $under = Entry::factory()->create(['type' => 'page', 'parent_id' => $grandchild->id]);
    $child->update(['parent_id' => $page->id]);
    $post = Entry::factory()->create(['type' => 'post']);

    $editor = entryEditor($page);

    foreach ([$page, $child, $under, $post] as $invalid) {
        $editor->set('values.parent_id', (string) $invalid->id)->call('save')->assertHasErrors('values.parent_id');
    }

    $editor->set('values.parent_id', (string) $company->id)->call('save')->assertHasNoErrors();
    expect($page->fresh()->parent_id)->toBe($company->id);

    $editor->set('values.parent_id', '')->call('save')->assertHasNoErrors();
    expect($page->fresh()->parent_id)->toBeNull();
});

test('keeps the parent of the entries of types that are not hierarchical, and the author of internal ones', function () {
    auth()->user()->grantAbilities(['themes.manage']);
    EntryType::register('book', [], 'core');
    $parent = Entry::factory()->create(['type' => 'book']);
    $book = Entry::factory()->create(['type' => 'book', 'parent_id' => $parent->id]);
    $layout = Layout::factory()->create(['user_id' => auth()->id()]);

    expect(entryEditor($book)->call('save')->assertHasNoErrors()->get('values'))->not->toHaveKey('parent_id')
        ->and(entryEditor($layout)->call('save')->assertHasNoErrors()->get('values'))->not->toHaveKeys(['date', 'user_id', 'parent_id'])
        ->and($book->fresh()->parent_id)->toBe($parent->id)
        ->and($layout->fresh()->user_id)->toBe(auth()->id());
});

test('shows the thumbnail and excerpt before the attributes and other meta after them, unless its position is lower', function () {
    Meta::register('mood', ['schema' => fn (): array => [Text::make('mood'), Text::make('subtitle')->position(15)], 'location' => 'entry.page'], 'plugins/moods');

    $names = array_column(entryEditor()->viewData('schema'), 'name');

    expect($names)->toBe(['thumbnail', 'excerpt', 'status', 'role', 'subtitle', 'slug', 'date', 'user_id', 'parent_id', ...array_slice($names, 9)])
        ->and(array_slice($names, 9))->toContain('mood', 'layout');
});
