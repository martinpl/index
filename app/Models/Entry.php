<?php

namespace App\Models;

use App\Blocks\BlockCollection;
use App\Casts\AsBlocks;
use App\Casts\AsEntryStatus;
use App\Entries\Layout;
use App\Enums\EntryStatus;
use App\Enums\EntryStatusContract;
use App\Facades\EntryType;
use App\Models\Concerns\BelongsToSite;
use App\Models\Concerns\HasMeta;
use App\Models\Concerns\HasOwner;
use App\Models\Concerns\HasSlug;
use App\Schema\Component;
use Database\Factories\EntryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

use function Illuminate\Support\enum_value;

/**
 * @property EntryStatusContract|string|null $status
 * @property BlockCollection $content
 *
 * @method static Builder<static> withAnyStatus()
 * @method static Builder<static> whereType(string $type)
 */
#[Fillable(['type', 'status', 'slug', 'name', 'content', 'user_id', 'parent_id', 'order', 'owner'])]
class Entry extends Model
{
    use BelongsToSite;

    /** @use HasFactory<EntryFactory> */
    use HasFactory;

    use HasMeta;
    use HasOwner;
    use HasSlug;

    const CREATED_AT = 'date';

    const UPDATED_AT = 'modified';

    /**
     * The entry type key, required in entry type classes.
     */
    public static string $type;

    protected $table = 'entries';

    protected bool $forceDeleting = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'content' => AsBlocks::class,
            'status' => AsEntryStatus::class,
        ];
    }

    /**
     * Determine if the content of the entry is made of blocks, unlike the content of entry types storing something else in it,
     * like the path of a file or the items of a menu.
     */
    public function hasBlocks(): bool
    {
        return ($this->getCasts()['content'] ?? null) === AsBlocks::class;
    }

    protected static function booting(): void
    {
        // Registered before the traits boot, so `HasSlug` makes the slug unique within the type.
        if (static::class !== self::class) {
            static::saving(function (Entry $entry): void {
                $entry->type ??= static::$type;
            });
        }
    }

    protected static function booted(): void
    {
        static::addGlobalScope('published', function (Builder $query): void {
            $query->whereIn($query->qualifyColumn('status'), static::publicStatuses());
        });

        static::creating(function (Entry $entry): void {
            $entry->status ??= EntryType::defaultStatus($entry->type);
        });

        static::saved(function (Entry $entry): void {
            if ($entry->isDirty('content')) {
                FileUsage::recordContent($entry);
            }
        });

        if (static::class !== self::class) {
            static::addGlobalScope('type', function (Builder $query): void {
                $query->whereType(static::$type);
            });
        }
    }

    /**
     * The keys of the statuses of the entries that the site shows: only published ones, whichever other statuses their type
     * has, while internal entries have public statuses of their own, like approved comments.
     *
     * @return list<string>
     */
    public static function publicStatuses(): array
    {
        return [EntryStatus::Publish->value];
    }

    /**
     * The entry type config when this class is registered as an entry type.
     *
     * @return array{name?: string, slug?: string}
     */
    public static function config(): array
    {
        return [];
    }

    /**
     * The meta schema of the entries of the type, see `Meta::register()`, which other ones may add to.
     *
     * @return list<Component>
     */
    public static function schema(): array
    {
        return [];
    }

    /**
     * Called after this class is registered as an entry type, with its attributes.
     *
     * @param  array{key: string, owner: string, ...}  $type
     */
    public static function registered(array $type): void
    {
        //
    }

    /**
     * Hydrate each row as the class registered for its entry type.
     */
    public function newFromBuilder($attributes = [], $connection = null): static
    {
        $model = EntryType::get(((array) $attributes)['type'] ?? '')['model'] ?? null;

        if ($model && is_subclass_of($model, static::class)) {
            return (new $model)->newFromBuilder($attributes, $connection);
        }

        return parent::newFromBuilder($attributes, $connection);
    }

    public function getMorphClass(): string
    {
        return 'entry';
    }

    public function getForeignKey(): string
    {
        return 'entry_id';
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Entry, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Entry::class);
    }

    /**
     * The names of the entries this entry may be put under, keyed by their ID: the ones of its type that are not trashed,
     * besides its current parent, leaving out itself and the entries under it.
     *
     * @return array<int, string>
     */
    public function parentChoices(): array
    {
        $entries = self::query()->withAnyStatus()->whereType($this->type)->orderBy('name')->get(['id', 'type', 'status', 'name', 'parent_id']);
        $excluded = $under = $this->exists ? [$this->getKey()] : [];

        while ($under) {
            $under = array_diff($entries->whereIn('parent_id', $under)->modelKeys(), $excluded);
            $excluded = [...$excluded, ...$under];
        }

        return $entries
            ->except($excluded)
            ->reject(fn (Entry $entry): bool => $entry->trashed() && $entry->getKey() !== $this->parent_id)
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * @return BelongsToMany<Term, $this>
     */
    public function terms(): BelongsToMany
    {
        return $this->termsOf(Term::class);
    }

    /**
     * The terms of the given term type class of this entry, like the folder of a file.
     *
     * @template TTerm of Term
     *
     * @param  class-string<TTerm>  $class
     * @return BelongsToMany<TTerm, $this>
     */
    protected function termsOf(string $class): BelongsToMany
    {
        return $this->belongsToMany($class, $this->siteTable('entry_term'));
    }

    /**
     * @return HasMany<EntryMeta, $this>
     */
    public function meta(): HasMany
    {
        return $this->hasMany(EntryMeta::class);
    }

    /**
     * The entry the site is showing, or null when it shows none, like on the dashboard.
     */
    public static function current(): ?Entry
    {
        return app()->bound(self::class) ? app(self::class) : null;
    }

    /**
     * Make the entry the one the site is showing, bound as an entry whatever its type, so `Entry::current()` finds it.
     */
    public function makeCurrent(): static
    {
        app()->instance(self::class, $this);

        return $this;
    }

    /**
     * The URL the entry is shown at, while entries the site does not show, like drafts and internal ones, have none.
     */
    public function url(): ?string
    {
        return $this->exists && $this->isPublic() && ! $this->isInternal() ? url($this->path()) : null;
    }

    public function path(): string
    {
        $slugs = [];
        for ($entry = $this; $entry; $entry = $entry->parent) {
            array_unshift($slugs, $entry->slug);
        }

        return ltrim((EntryType::get($this->type)['slug'] ?? '').'/'.implode('/', $slugs), '/');
    }

    /**
     * Determine if the entry has a status of its type that the site shows, like published.
     */
    public function isPublic(): bool
    {
        return in_array(enum_value($this->status), EntryType::publicStatuses($this->type), true);
    }

    public function trashed(): bool
    {
        return $this->status === EntryStatus::Trash;
    }

    /**
     * The URL editing the entry in the dashboard, or null when its type has no editor, like comments.
     */
    public function editUrl(): ?string
    {
        return EntryType::get($this->type)['editor'] ?? null
            ? route('dashboard.entries.edit', [$this->type, $this])
            : null;
    }

    /**
     * Determine if the entry may be moved to the trash, which only saved entries that are not trashed yet may.
     */
    public function trashable(): bool
    {
        return $this->exists && ! $this->trashed();
    }

    /**
     * Determine if the entries of the type are internal, used by the site without being its content, like layouts.
     */
    public static function isInternal(): bool
    {
        return false;
    }

    /**
     * The rules of the content the JSON API takes for the entries of the type, when it is not made of blocks, like the text of
     * a comment, or none to leave their content out. An update only needs the content it changes, even when it is required.
     *
     * @return list<mixed>
     */
    public function contentRules(): array
    {
        return [];
    }

    /**
     * The rules of the ID of the parent the JSON API takes for the entries of the type, like the entry a comment is on, or none
     * to leave their parent out. An update only needs the parent it changes, even when it is required.
     *
     * @return list<mixed>
     */
    public function parentRules(): array
    {
        return [];
    }

    /**
     * The features the entries of the type have unless its config turns them off, while internal entries,
     * like layouts and files, have none.
     *
     * @return list<string>
     */
    public static function defaultFeatures(): array
    {
        return ['thumbnail', 'excerpt', 'layout'];
    }

    /**
     * Determine if the entry type of the entry supports the feature, like comments.
     */
    public function hasFeature(string $feature): bool
    {
        return EntryType::hasFeature($this->type, $feature);
    }

    /**
     * The layout the entry is shown in: the one chosen for it, or the default one, while entries of the types without
     * the `layout` feature, like internal ones, have none. Remembered for the entry until another one is chosen.
     */
    public function layout(): ?Layout
    {
        if (! $this->hasFeature('layout')) {
            return null;
        }

        $slug = $this->getMeta('layout');

        return once(fn (): ?Layout => Layout::namedOrDefault($slug));
    }

    /**
     * The ID of the file chosen to represent the entry, like in lists of entries, or null when none is chosen.
     */
    public function thumbnail(): ?int
    {
        return $this->getMeta('thumbnail');
    }

    /**
     * The summary written for the entry, or null when none is written.
     */
    public function excerpt(): ?string
    {
        return $this->getMeta('excerpt');
    }

    public function metaLocations(): array
    {
        return EntryType::metaLocations($this->type ?? static::$type);
    }

    /**
     * The HTML showing the entry on the site: its content in its layout, or alone when it has none.
     */
    public function render(): HtmlString
    {
        return $this->layout()?->wrap($this->content) ?? new HtmlString($this->content->toHtml());
    }

    /**
     * Restore the trashed entry to the status the entries of its type start with, like draft.
     */
    public function restore(): bool
    {
        return $this->update(['status' => EntryType::defaultStatus($this->type)]);
    }

    /**
     * Save a copy of the entry, with its content, meta and terms, starting with the status the entries of its type start
     * with, like draft, and a slug of its own.
     *
     * @param  array<string, mixed>  $attributes  The attributes to override in the copy, like its author.
     */
    public function duplicate(array $attributes = []): static
    {
        return DB::transaction(function () use ($attributes): static {
            $copy = $this->replicate(['slug']);
            $copy->fill([
                'name' => __(':name (copy)', ['name' => $this->name]),
                'status' => EntryType::defaultStatus($this->type),
                'owner' => 'core',
                ...$attributes,
            ])->save();

            $copy->meta()->createMany($this->meta->map->only(['key', 'value', 'owner']));
            $copy->terms()->attach($this->terms()->allRelatedIds());

            return $copy;
        });
    }

    public function forceDelete(): ?bool
    {
        $this->forceDeleting = true;

        return tap($this->delete(), fn () => $this->forceDeleting = false);
    }

    public function isForceDeleting(): bool
    {
        return $this->forceDeleting;
    }

    protected function performDeleteOnModel(): void
    {
        if ($this->forceDeleting) {
            parent::performDeleteOnModel();

            return;
        }

        $this->update(['status' => EntryStatus::Trash]);
    }

    #[Scope]
    protected function withAnyStatus(Builder $query): void
    {
        $query->withoutGlobalScope('published');
    }

    /**
     * Scope to the entries of the given entry type.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function whereType(Builder $query, string $type): void
    {
        $query->where($query->qualifyColumn('type'), $type);
    }
}
