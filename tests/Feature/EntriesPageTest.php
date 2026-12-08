<?php

use App\Enums\EntryStatus;
use App\Facades\Action;
use App\Facades\EntryType;
use App\Facades\Filter;
use App\Listing\Action as ListingAction;
use App\Models\Entry;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\assertDatabaseMissing;
use function Pest\Laravel\get;

beforeEach(function () {
    actingAs(entryManager());
});

function entryManager(): User
{
    return tap(User::factory()->create())->grantAbilities(['entries.manage']);
}

function entriesPage(): Testable
{
    return Livewire::test('pages::dashboard.entries', ['type' => 'page']);
}

test('users without the ability cannot manage entries', function () {
    actingAs(User::factory()->create());

    get(route('dashboard.entries', 'page'))->assertForbidden();
    get(route('dashboard.home'))->assertDontSee(route('dashboard.entries', 'page'));
});

test('requires the ability of the entry type', function () {
    EntryType::register('product', ['can' => 'entries.product.manage'], 'core');

    get(route('dashboard.entries', 'product'))->assertForbidden();
    get(route('dashboard.home'))->assertDontSee(route('dashboard.entries', 'product'));

    actingAs(tap(User::factory()->create())->grantAbilities(['entries.product.manage']));

    get(route('dashboard.entries', 'product'))->assertOk();
    get(route('dashboard.entries', 'page'))->assertForbidden();
});

test('lists the entries of the type except trashed ones', function () {
    Entry::factory()->published()->create(['type' => 'page', 'name' => 'About us']);
    Entry::factory()->create(['type' => 'page', 'name' => 'Draft page']);
    Entry::factory()->create(['type' => 'page', 'name' => 'Trashed page', 'status' => EntryStatus::Trash]);
    Entry::factory()->create(['type' => 'post', 'name' => 'Some post']);

    entriesPage()
        ->assertSeeText(['About us', 'Draft page — Draft'])
        ->assertDontSeeText('About us — Draft')
        ->assertDontSee(['Trashed page', 'Some post'])
        ->set('tab', 'trash')
        ->assertSee('Trashed page')
        ->assertDontSee(['About us', 'Draft page'])
        ->set('tab', 'draft')
        ->assertSee('Draft page')
        ->assertDontSeeText('Draft page — Draft');
});

test('labels the pages assigned to a page role', function () {
    $home = Entry::factory()->published()->create(['type' => 'page', 'name' => 'Welcome']);
    Entry::factory()->create(['type' => 'page', 'name' => 'About us']);
    Setting::set('page_roles', ['home' => $home->id], 'core');

    entriesPage()
        ->assertSeeText(['Welcome — Home page', 'About us — Draft'])
        ->assertDontSeeText('About us — Draft, Home page');
});

test('plugins hook into listing the entries of every type, and then of a single type', function () {
    $listed = [];
    Action::add('entries.listing', function (string $type) use (&$listed): void {
        $listed[] = "every $type";
    });
    Action::add('entries.page.listing', function () use (&$listed): void {
        $listed[] = 'page';
    });
    Filter::add('entry.states', fn (array $states, Entry $entry): array => [...$states, 'type' => $entry->type]);
    Filter::add('entries.page.states', fn (array $states): array => [...$states, 'page' => 'Only pages']);
    Filter::add('entries.actions', fn (array $actions, string $type): array => [...$actions, ListingAction::make('export')->label("Export {$type}s")->url(fn (): string => '/export')]);
    Filter::add('entries.page.actions', fn (array $actions): array => [...$actions, ListingAction::make('print')->label('Print page')->url(fn (): string => '/print')]);
    Filter::add('entries.records', fn (Builder $entries, string $type): Builder => $entries->where('name', '!=', "Hidden $type"));
    Entry::factory()->create(['type' => 'page', 'name' => 'About us']);
    Entry::factory()->create(['type' => 'page', 'name' => 'Hidden page']);

    $page = entriesPage();

    expect($listed)->toBe(['every page', 'page']);
    $page->assertSeeText(['About us — Draft, page, Only pages', 'Export pages', 'Print page'])->assertDontSeeText('Hidden page');
});

test('does not run the listing hooks for users who may not list the entries', function () {
    $ran = false;
    Action::add('entries.listing', function () use (&$ran): void {
        $ran = true;
    });
    actingAs(User::factory()->create());

    get(route('dashboard.entries', 'page'))->assertForbidden();

    expect($ran)->toBeFalse();
});

test('searches and sorts the entries of the tab', function () {
    Entry::factory()->published()->create(['type' => 'page', 'name' => 'Beta']);
    Entry::factory()->published()->create(['type' => 'page', 'name' => 'Alpha']);
    Entry::factory()->create(['type' => 'page', 'name' => 'Alpha draft']);

    entriesPage()
        ->set('search', 'alpha')
        ->assertSee(['Alpha', 'Alpha draft'])
        ->assertDontSee('Beta')
        ->set('tab', 'publish')
        ->assertDontSee('Alpha draft')
        ->set('search', '')
        ->call('sortBy', 'name')
        ->assertSeeInOrder(['Alpha', 'Beta'])
        ->call('sortBy', 'name')
        ->assertSeeInOrder(['Beta', 'Alpha']);
});

test('reorders the entries by dragging them in the custom order', function () {
    $first = Entry::factory()->create(['type' => 'page', 'name' => 'First', 'order' => 0]);
    $second = Entry::factory()->create(['type' => 'page', 'name' => 'Second', 'order' => 1]);
    $third = Entry::factory()->create(['type' => 'page', 'name' => 'Third', 'order' => 2]);
    $post = Entry::factory()->create(['type' => 'post', 'order' => 7]);

    entriesPage()
        ->assertSeeHtml(['wire:sort="reorder"', 'wire:sort:item="'.$third->id.'"'])
        ->call('sortBy', 'name')
        ->assertDontSeeHtml('wire:sort="reorder"')
        ->call('reorder', $third->id, 0)
        ->call('sortBy', 'order', 'asc')
        ->call('reorder', $third->id, 0)
        ->assertSeeInOrder(['Third', 'First', 'Second'])
        ->call('reorder', $third->id, 2)
        ->assertSeeInOrder(['First', 'Second', 'Third']);

    expect([$first->fresh()->order, $second->fresh()->order, $third->fresh()->order, $post->fresh()->order])->toBe([0, 1, 2, 7]);
});

test('lists the entries sharing a position newest first, keeping that order when reordering', function () {
    $older = Entry::factory()->create(['type' => 'page', 'name' => 'Older', 'date' => now()->subDays(2)]);
    $newer = Entry::factory()->create(['type' => 'page', 'name' => 'Newer', 'date' => now()->subDay()]);
    $newest = Entry::factory()->create(['type' => 'page', 'name' => 'Newest', 'date' => now()]);

    entriesPage()
        ->assertSeeInOrder(['Newest', 'Newer', 'Older'])
        ->call('reorder', $older->id, 1)
        ->assertSeeInOrder(['Newest', 'Older', 'Newer']);

    expect([$newest->fresh()->order, $older->fresh()->order, $newer->fresh()->order])->toBe([0, 1, 2]);
});

test('reorders an entry among the entries of the tab', function () {
    $draft = Entry::factory()->create(['type' => 'page', 'name' => 'Draft', 'order' => 0]);
    $published = Entry::factory()->published()->create(['type' => 'page', 'name' => 'Published', 'order' => 1]);
    $other = Entry::factory()->create(['type' => 'page', 'name' => 'Other draft', 'order' => 2]);

    entriesPage()
        ->set('tab', 'draft')
        ->call('reorder', $other->id, 0);

    expect([$other->fresh()->order, $draft->fresh()->order, $published->fresh()->order])->toBe([0, 1, 2]);
});

test('ignores unsupported sorting and tabs', function () {
    Entry::factory()->create(['type' => 'page', 'name' => 'Trashed page', 'status' => EntryStatus::Trash]);

    entriesPage()
        ->call('sortBy', 'user')
        ->assertSet('sort', null)
        ->set('tab', 'unknown')
        ->assertDontSee('Trashed page');
});

test('shows the tabs with their counts, hiding empty ones', function () {
    $user = entryManager();
    actingAs($user);
    Entry::factory()->published()->create(['type' => 'page', 'user_id' => $user->id]);
    Entry::factory()->published()->create(['type' => 'page']);
    Entry::factory()->create(['type' => 'page', 'user_id' => $user->id]);

    entriesPage()
        ->assertSeeInOrder(['All', '3', 'Mine', '2', 'Published', '2', 'Drafts', '1'])
        ->assertDontSeeHtml('listing-tab-trash');

    entriesPage()->set('tab', 'mine')->assertViewHas('listing', fn (array $listing): bool => $listing['records']->total() === 2);
});

test('toggles the hideable columns', function () {
    entriesPage()
        ->assertSet('hiddenColumns', ['modified'])
        ->call('toggleColumn', 'modified')
        ->assertSet('hiddenColumns', [])
        ->call('toggleColumn', 'user')
        ->assertSet('hiddenColumns', ['user'])
        ->call('toggleColumn', 'name')
        ->assertSet('hiddenColumns', ['user']);
});

test('moves an entry to the trash, restores and deletes it', function () {
    $entry = Entry::factory()->published()->create(['type' => 'page']);

    entriesPage()
        ->call('runAction', 'delete', $entry->id)
        ->call('runAction', 'trash', $entry->id)
        ->assertDispatched('toast', title: '1 entry moved to the trash.');

    expect($entry->refresh()->status)->toBe(EntryStatus::Trash->value);

    entriesPage()
        ->set('tab', 'trash')
        ->call('runAction', 'restore', $entry->id);

    expect($entry->refresh()->status)->toBe(EntryStatus::Draft->value);

    $entry->delete();

    entriesPage()
        ->set('tab', 'trash')
        ->call('runAction', 'delete', $entry->id);

    assertDatabaseMissing('entries', ['id' => $entry->id]);
});

test('runs a bulk action on the selected entries of the type', function () {
    $pages = Entry::factory(2)->create(['type' => 'page']);
    $post = Entry::factory()->create(['type' => 'post']);

    entriesPage()
        ->set('selected', [...$pages->pluck('id')->map(fn (int $id): string => (string) $id), (string) $post->id])
        ->assertSeeHtml('data-value="trash"')
        ->assertDontSee(['Restore', 'Delete permanently'])
        ->call('runAction', 'trash')
        ->assertSet('selected', [])
        ->assertDispatched('toast', title: '2 entries moved to the trash.')
        ->set('tab', 'trash')
        ->assertSeeHtml(['data-value="restore"', 'data-value="delete"'])
        ->assertDontSeeHtml('data-value="trash"');

    expect(Entry::withAnyStatus()->where('status', EntryStatus::Trash)->pluck('id')->all())->toBe($pages->pluck('id')->all());
    assertDatabaseHas('entries', ['id' => $post->id, 'status' => EntryStatus::Draft->value]);
});

test('rejects unknown actions and running a single entry action in bulk', function () {
    entriesPage()->call('runAction', 'missing', 1)->assertNotFound();
    entriesPage()->call('runAction', 'view')->assertNotFound();
});

test('duplicates the selected entries as drafts of the current user', function () {
    $user = entryManager();
    actingAs($user);
    $pages = Entry::factory(2)->published()->sequence(['name' => 'About us'], ['name' => 'Contact'])->create(['type' => 'page']);
    $trashed = Entry::factory()->create(['type' => 'page', 'name' => 'Old', 'status' => EntryStatus::Trash]);

    entriesPage()
        ->set('selected', [...$pages->pluck('id')->map(fn (int $id): string => (string) $id), (string) $trashed->id])
        ->call('runAction', 'duplicate')
        ->assertDispatched('toast', title: '2 entries duplicated.')
        ->assertSeeText(['About us (copy) — Draft', 'Contact (copy) — Draft']);

    expect(Entry::withAnyStatus()->where('user_id', $user->id)->pluck('name')->sort()->values()->all())->toBe(['About us (copy)', 'Contact (copy)'])
        ->and(Entry::withAnyStatus()->where('name', 'Old (copy)')->exists())->toBeFalse();
});
