<?php

use App\Entries\Section;
use App\Facades\EntryType;
use App\Facades\Filter;
use App\Facades\TermType;
use App\Models\Term;
use App\Models\User;
use App\Terms\FileFolder;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\assertDatabaseMissing;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

beforeEach(function (): void {
    EntryType::register('post', [], 'core');
    TermType::register('category', ['entry_types' => ['post'], 'hierarchical' => true], 'core');
    TermType::register('tag', ['entry_types' => ['post']], 'core');
});

function actingAsTermManager(): User
{
    return Sanctum::actingAs(tap(User::factory()->create())->grantAbilities(['entries.manage']));
}

test('lists the terms of the type to users with a token, by name', function () {
    Sanctum::actingAs(User::factory()->create());
    $news = Term::factory()->create(['type' => 'category', 'name' => 'News']);
    $art = Term::factory()->create(['type' => 'category', 'name' => 'Art']);
    $child = Term::factory()->create(['type' => 'category', 'name' => 'Local', 'parent_id' => $news->id]);
    Term::factory()->create(['type' => 'tag']);

    getJson(route('api.terms.index', 'category'))
        ->assertOk()
        ->assertJsonPath('data.*.id', [$art->id, $child->id, $news->id])
        ->assertJsonPath('data.1.parent_id', $news->id);

    getJson(route('api.terms.index', ['category', 'parent' => $news->id]))->assertJsonPath('data.*.id', [$child->id]);
    getJson(route('api.terms.index', ['category', 'slug' => $art->slug]))->assertJsonPath('data.*.id', [$art->id]);
    getJson(route('api.terms.show', ['category', $art]))->assertOk()->assertJsonPath('data.name', 'Art');
    getJson(route('api.terms.show', ['tag', $art]))->assertNotFound();
});

test('hides unknown term types, and those of internal entry types, from users who may not manage them', function () {
    TermType::register('style', ['entry_types' => [Section::$type], 'can' => 'themes.manage'], 'core');
    $style = Term::factory()->create(['type' => 'style']);

    actingAsTermManager();

    getJson(route('api.terms.index', 'missing'))->assertNotFound();
    getJson(route('api.terms.index', 'style'))->assertNotFound();

    Sanctum::actingAs(tap(User::factory()->create())->grantAbilities(['themes.manage']));

    getJson(route('api.terms.index', 'style'))->assertJsonPath('data.*.id', [$style->id]);
});

test('leaves out the term types not in the API', function () {
    TermType::register('label', ['entry_types' => ['post'], 'api' => false], 'core');
    $label = Term::factory()->create(['type' => 'label']);

    actingAsTermManager();

    getJson(route('api.terms.index', 'label'))->assertNotFound();
    getJson(route('api.terms.show', ['label', $label]))->assertNotFound();
    postJson(route('api.terms.store', 'label'), ['name' => 'Sale'])->assertNotFound();
    patchJson(route('api.terms.update', ['label', $label]), ['name' => 'Sale'])->assertNotFound();
    deleteJson(route('api.terms.destroy', ['label', $label]))->assertNotFound();

    assertDatabaseHas('terms', ['id' => $label->id, 'name' => $label->name]);
});

test('manages file folders for users who may manage files', function () {
    Sanctum::actingAs(tap(User::factory()->create())->grantAbilities(['entries.file.manage']));
    $folder = FileFolder::factory()->create(['name' => 'Photos']);

    getJson(route('api.terms.index', FileFolder::$type))->assertJsonPath('data.*.id', [$folder->id]);
    postJson(route('api.terms.store', FileFolder::$type), ['name' => 'Summer', 'parent_id' => $folder->id])->assertCreated();

    assertDatabaseHas('terms', ['type' => FileFolder::$type, 'name' => 'Summer', 'parent_id' => $folder->id]);
});

test('requires a valid token, and the ability of the term type to add, update or delete terms', function () {
    TermType::register('brand', ['entry_types' => ['post'], 'can' => 'terms.brand.manage'], 'core');
    $brand = Term::factory()->create(['type' => 'brand']);

    getJson(route('api.terms.index', 'brand'))->assertUnauthorized();
    getJson(route('api.terms.show', ['brand', $brand]))->assertUnauthorized();
    postJson(route('api.terms.store', 'brand'), ['name' => 'Acme'])->assertUnauthorized();

    actingAsTermManager();

    postJson(route('api.terms.store', 'brand'), ['name' => 'Acme'])->assertForbidden();
    patchJson(route('api.terms.update', ['brand', $brand]), ['name' => 'Acme'])->assertForbidden();
    deleteJson(route('api.terms.destroy', ['brand', $brand]))->assertForbidden();

    assertDatabaseMissing('terms', ['name' => 'Acme']);
});

test('adds a term', function () {
    actingAsTermManager();
    $parent = Term::factory()->create(['type' => 'category']);

    postJson(route('api.terms.store', 'category'), ['name' => 'Local News', 'description' => 'Around town.', 'parent_id' => $parent->id, 'owner' => 'plugins/evil'])
        ->assertCreated()
        ->assertJsonPath('data.slug', 'local-news');

    assertDatabaseHas('terms', ['type' => 'category', 'name' => 'Local News', 'slug' => 'local-news', 'description' => 'Around town.', 'parent_id' => $parent->id, 'owner' => 'core']);
});

test('validates terms like the terms page', function () {
    actingAsTermManager();
    $tag = Term::factory()->create(['type' => 'tag', 'slug' => 'taken']);

    postJson(route('api.terms.store', 'tag'), ['slug' => 'taken', 'parent_id' => $tag->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'name' => 'The name field is required.',
            'slug' => 'The slug has already been taken.',
            'parent_id' => 'The parent field must be missing.',
        ]);
});

test('does not put a term under itself or the terms under it', function () {
    actingAsTermManager();
    $term = Term::factory()->create(['type' => 'category']);
    $child = Term::factory()->create(['type' => 'category', 'parent_id' => $term->id]);
    $tag = Term::factory()->create(['type' => 'tag']);

    foreach ([$term, $child, $tag] as $parent) {
        patchJson(route('api.terms.update', ['category', $term]), ['parent_id' => $parent->id])
            ->assertJsonValidationErrors(['parent_id' => 'The selected parent is invalid.']);
    }

    expect($term->fresh()->parent_id)->toBeNull();
});

test('updates only the given values of a term', function () {
    actingAsTermManager();
    $term = Term::factory()->create(['type' => 'category', 'name' => 'Old', 'slug' => 'old', 'description' => 'Keep me.']);

    patchJson(route('api.terms.update', ['category', $term]), ['name' => 'New'])
        ->assertOk()
        ->assertJsonPath('data.name', 'New');

    assertDatabaseHas('terms', ['id' => $term->id, 'name' => 'New', 'slug' => 'old', 'description' => 'Keep me.']);
});

test('deletes a term', function () {
    actingAsTermManager();
    $term = Term::factory()->create(['type' => 'tag']);

    deleteJson(route('api.terms.destroy', ['tag', $term]))->assertNoContent();
    deleteJson(route('api.terms.destroy', ['category', Term::factory()->create(['type' => 'tag'])]))->assertNotFound();

    assertDatabaseMissing('terms', ['id' => $term->id]);
});

test('lets plugins change the fields of the terms of a type', function () {
    Sanctum::actingAs(User::factory()->create());
    Filter::add('api.term.category', fn (array $data, Term $term): array => [...$data, 'color' => "color of $term->slug"]);
    $category = Term::factory()->create(['type' => 'category']);
    $tag = Term::factory()->create(['type' => 'tag']);

    getJson(route('api.terms.show', ['category', $category]))->assertJsonPath('data.color', "color of $category->slug");
    getJson(route('api.terms.show', ['tag', $tag]))->assertJsonMissingPath('data.color');
});
