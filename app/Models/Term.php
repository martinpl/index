<?php

namespace App\Models;

use App\Facades\TermType;
use App\Models\Concerns\BelongsToSite;
use App\Models\Concerns\HasMeta;
use App\Models\Concerns\HasOwner;
use App\Models\Concerns\HasSlug;
use Database\Factories\TermFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @method static Builder<static> whereType(string $type)
 */
#[Fillable(['type', 'slug', 'name', 'description', 'parent_id', 'order', 'owner'])]
class Term extends Model
{
    use BelongsToSite;

    /** @use HasFactory<TermFactory> */
    use HasFactory;

    use HasMeta;
    use HasOwner;
    use HasSlug;

    /**
     * The term type key, required in term type classes.
     */
    public static string $type;

    public $timestamps = false;

    protected $table = 'terms';

    protected $attributes = [
        'order' => 0,
    ];

    protected static function booting(): void
    {
        // Registered before the traits boot, so `HasSlug` makes the slug unique within the type.
        if (static::class !== self::class) {
            static::saving(function (Term $term): void {
                $term->type ??= static::$type;
            });
        }
    }

    protected static function booted(): void
    {
        if (static::class !== self::class) {
            static::addGlobalScope('type', function (Builder $query): void {
                $query->whereType(static::$type);
            });
        }
    }

    /**
     * The term type config when this class is registered as a term type.
     *
     * @return array{name?: string, entry_types?: list<string>, hierarchical?: bool, can?: string, ui?: bool}
     */
    public static function config(): array
    {
        return [];
    }

    /**
     * Called after this class is registered as a term type, with its attributes.
     *
     * @param  array{key: string, owner: string, ...}  $type
     */
    public static function registered(array $type): void
    {
        //
    }

    /**
     * Hydrate each row as the class registered for its term type.
     */
    public function newFromBuilder($attributes = [], $connection = null): static
    {
        $model = TermType::get(((array) $attributes)['type'] ?? '')['model'] ?? null;

        if ($model && is_subclass_of($model, static::class)) {
            return (new $model)->newFromBuilder($attributes, $connection);
        }

        return parent::newFromBuilder($attributes, $connection);
    }

    public function getMorphClass(): string
    {
        return 'term';
    }

    public function getForeignKey(): string
    {
        return 'term_id';
    }

    /**
     * The given terms listed depth first, each followed by its children, with how deep it is, terms whose parent is not given
     * listed at the top level.
     *
     * @template TTerm of Term
     *
     * @param  Collection<int, TTerm>  $terms
     * @return list<array{term: TTerm, depth: int}>
     */
    public static function nest(Collection $terms): array
    {
        $keys = array_flip($terms->modelKeys());
        $children = $terms->groupBy(fn (Term $term): int => isset($keys[$term->parent_id]) ? $term->parent_id : 0);

        $nested = [];

        $add = function (int $parent, int $depth) use (&$add, &$nested, $children): void {
            foreach ($children->get($parent, []) as $term) {
                $nested[] = ['term' => $term, 'depth' => $depth];
                $add($term->getKey(), $depth + 1);
            }
        };

        $add(0, 0);

        return $nested;
    }

    /**
     * The names of the terms of this term type class, or of the given term type, keyed by their ID, each listed under its
     * parent and indented by its depth, like the options of a select.
     *
     * @return array<int, string>
     */
    public static function choices(?string $type = null): array
    {
        return static::nestedChoices($type);
    }

    /**
     * The choices of the terms this term may be put under: the terms of its type, leaving out itself and the terms under it.
     *
     * @return array<int, string>
     */
    public function parentChoices(): array
    {
        return static::nestedChoices($this->type, except: $this);
    }

    /**
     * @return array<int, string>
     */
    protected static function nestedChoices(?string $type, ?Term $except = null): array
    {
        $terms = static::query()
            ->when($type, fn (Builder $query, string $type) => $query->whereType($type))
            ->orderBy('name')
            ->get();

        $choices = [];
        $skipDeeperThan = null;

        foreach (static::nest($terms) as ['term' => $term, 'depth' => $depth]) {
            if ($skipDeeperThan !== null && $depth > $skipDeeperThan) {
                continue;
            }

            $skipDeeperThan = null;

            if ($except?->is($term)) {
                $skipDeeperThan = $depth;

                continue;
            }

            $choices[$term->getKey()] = str_repeat('— ', $depth).$term->name;
        }

        return $choices;
    }

    /**
     * @return BelongsTo<Term, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    /**
     * The terms directly under this term, of its term type.
     *
     * @return HasMany<static, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(static::class, 'parent_id');
    }

    /**
     * The entries with this term.
     *
     * @return BelongsToMany<Entry, $this>
     */
    public function entries(): BelongsToMany
    {
        return $this->entriesOf(Entry::class);
    }

    /**
     * The entries of the given entry type class with this term, like the files in a folder, each in the scope of its class,
     * which internal entry types need, as entries are scoped to published ones.
     *
     * @template TEntry of Entry
     *
     * @param  class-string<TEntry>  $class
     * @return BelongsToMany<TEntry, $this>
     */
    protected function entriesOf(string $class): BelongsToMany
    {
        return $this->belongsToMany($class, $this->siteTable('entry_term'));
    }

    /**
     * @return HasMany<TermMeta, $this>
     */
    public function meta(): HasMany
    {
        return $this->hasMany(TermMeta::class);
    }

    public function metaLocations(): array
    {
        return ['term', 'term.'.($this->type ?? static::$type)];
    }

    /**
     * Scope to the terms of the given term type.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function whereType(Builder $query, string $type): void
    {
        $query->where($query->qualifyColumn('type'), $type);
    }
}
