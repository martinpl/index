<?php

use App\Facades\EntryFeature;
use App\Facades\EntryType;
use App\Facades\Meta;
use App\Models\Entry;
use App\Models\Term;
use App\Models\User;
use App\Schema\Collapsible;
use App\Schema\Text;
use App\Schema\Toggle;
use App\Schema\View;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    actingAs(tap(User::factory()->create())->grantAbilities(['entries.manage']));
});

class SchemaBook extends Entry
{
    public static string $type = 'book';

    public static function defaultFeatures(): array
    {
        return ['reviews'];
    }

    public static function schema(): array
    {
        return [Text::make('isbn')];
    }
}

/**
 * The meta defined at the locations, with its owner.
 *
 * @param  list<string>  $locations
 * @return array<string, string>
 */
function metaOwners(array $locations): array
{
    return array_map(fn (array $meta): string => $meta['owner'], Meta::holders($locations));
}

test('collects the meta of an entry type from all its schemas by position', function () {
    Meta::register('seo', ['schema' => fn (): array => [Text::make('seo_title')], 'position' => 50], 'plugins/seo');
    EntryFeature::register('reviews', ['schema' => fn (): array => [Text::make('rating')], 'position' => 20], 'plugins/reviews');
    Meta::register('mood', ['schema' => fn (): array => [Text::make('mood')], 'location' => ['entry.book', 'term.genre'], 'position' => 5], 'plugins/moods');
    Meta::register('stock', ['schema' => fn (): array => [Text::make('stock')], 'location' => 'entry.product'], 'plugins/shop');
    EntryType::register(SchemaBook::class, [], 'plugins/books');

    expect(metaOwners((new SchemaBook)->metaLocations()))->toBe([
        'isbn' => 'plugins/books',
        'mood' => 'plugins/moods',
        'rating' => 'plugins/reviews',
        'seo_title' => 'plugins/seo',
    ]);
});

test('reads and saves only registered meta of terms and users', function (string $location, Closure $model) {
    Meta::register('color', ['schema' => fn (): array => [Text::make('color')->default('red')], 'location' => $location], 'plugins/colors');
    Meta::register('elsewhere', ['schema' => fn (): array => [Text::make('elsewhere')]], 'plugins/colors');
    $model = $model();

    expect($model->metaValues())->toBe(['color' => 'red']);

    $model->saveMeta(['color' => 'blue', 'roles' => ['administrator'], 'elsewhere' => 'ignored']);

    expect($model->metaValues())->toBe(['color' => 'blue'])
        ->and($model->meta()->get(['key', 'value', 'owner'])->toArray())->toBe([['key' => 'color', 'value' => 'blue', 'owner' => 'plugins/colors']]);
})->with([
    'all terms' => ['term', fn () => Term::factory()->create(['type' => 'genre'])],
    'terms of one type' => ['term.genre', fn () => Term::factory()->create(['type' => 'genre'])],
    'users' => ['user', fn () => User::factory()->create()],
]);

test('rejects a duplicate key naming its owner', function () {
    Meta::register('seo', ['schema' => fn (): array => []], 'plugins/seo');

    Meta::register('seo', ['schema' => fn (): array => []], 'core');
})->throws(DomainException::class, 'Meta [seo] is already registered by [plugins/seo].');

test('the editor shows fields, collapsibles and views by position', function () {
    Meta::register('seo', ['schema' => fn (): array => [Collapsible::make('Search engines')->schema([Text::make('seo_title')->label('SEO title')])], 'position' => 35], 'plugins/seo');
    Meta::register('moods', ['schema' => fn (): array => [View::make('schema.terms')->with(fn (): array => ['termType' => 'mood', 'name' => 'Moods', 'terms' => []])], 'position' => 25], 'plugins/moods');

    Livewire::test('pages::dashboard.entry', ['type' => 'page'])
        ->assertSeeInOrder(['Thumbnail', 'Excerpt', 'Status', 'Role', 'Slug', 'Date', 'Author', 'Parent', 'No moods yet.', 'Search engines', 'wire:model="values.seo_title"'], false);
});

test('the editor opens a collapsible with an invalid field', function () {
    Meta::register('seo', ['schema' => fn (): array => [Collapsible::make('Search engines')->schema([Text::make('seo_title')->rules('max:10')])]], 'plugins/seo');

    Livewire::test('pages::dashboard.entry', ['type' => 'page'])
        ->assertSee('data-invalid="false"', false)
        ->set('name', 'About')
        ->set('values.seo_title', 'Far too long a title')
        ->call('save')
        ->assertHasErrors('values.seo_title')
        ->assertSee('data-invalid="true"', false);
});

test('the editor loads saved meta, falling back to defaults', function () {
    Meta::register('seo', ['schema' => fn (): array => [
        Text::make('seo_title')->label('SEO title'),
        Toggle::make('seo_index')->default(true),
    ]], 'plugins/seo');
    $entry = Entry::factory()->create(['type' => 'page']);
    $entry->setMeta('seo_title', 'About us | Index', 'plugins/seo');

    Livewire::test('pages::dashboard.entry', ['type' => 'page', 'entry' => $entry->id])
        ->assertSet('values.seo_title', 'About us | Index')
        ->assertSet('values.seo_index', true)
        ->assertSeeInOrder(['SEO title', 'wire:model="values.seo_title"'], false);
});

test('the editor validates meta and saves it with the owner of its schema', function () {
    Meta::register('seo', ['schema' => fn (): array => [
        Text::make('seo_title')->rules('max:10'),
        Text::make('seo_description'),
    ]], 'plugins/seo');
    $entry = Entry::factory()->create(['type' => 'page']);
    $entry->setMeta('seo_description', 'Old', 'plugins/seo');

    Livewire::test('pages::dashboard.entry', ['type' => 'page', 'entry' => $entry->id])
        ->set('values.seo_title', 'Far too long a title')
        ->call('save')
        ->assertHasErrors('values.seo_title')
        ->set('values.seo_title', 'About us')
        ->set('values.seo_description', '')
        ->set('values.injected', 'ignored')
        ->call('save')
        ->assertHasNoErrors();

    expect($entry->meta()->get(['key', 'value', 'owner'])->toArray())->toBe([
        ['key' => 'seo_title', 'value' => 'About us', 'owner' => 'plugins/seo'],
    ]);
});

test('the editor does not save hidden meta', function () {
    Meta::register('secret', ['schema' => fn (): array => [Text::make('secret')->visible(fn (): bool => auth()->user()->can('secrets.manage'))]], 'core');
    $entry = Entry::factory()->create(['type' => 'page']);

    Livewire::test('pages::dashboard.entry', ['type' => 'page', 'entry' => $entry->id])
        ->set('values.secret', 'injected')
        ->call('save')
        ->assertHasNoErrors();

    expect($entry->hasMeta('secret'))->toBeFalse();
});

test('stores no meta for the default value of a field, reading it as the default', function () {
    Meta::register('mood', ['schema' => fn (): array => [Text::make('mood')->default('calm'), Toggle::make('pinned')->default(true)], 'location' => 'entry.page'], 'plugins/moods');
    $page = Entry::factory()->create(['type' => 'page'])->fresh();

    $page->saveMeta(['mood' => 'happy', 'pinned' => false]);
    expect($page->getMeta('mood'))->toBe('happy')
        ->and($page->getMeta('pinned'))->toBeFalse();

    $page->saveMeta(['mood' => 'calm', 'pinned' => true]);
    expect($page->meta()->count())->toBe(0)
        ->and($page->metaValues())->toMatchArray(['mood' => 'calm', 'pinned' => true]);
});
