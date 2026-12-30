<?php

namespace App\Models\Concerns;

use App\Facades\Meta as MetaFacade;
use App\Models\Meta;
use App\Schema\Field;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

trait HasMeta
{
    /**
     * @return HasMany<Meta, $this>
     */
    abstract public function meta(): HasMany;

    /**
     * The locations of the meta schemas defining the meta of the model, see `Meta::register()`.
     *
     * @return list<string>
     */
    abstract public function metaLocations(): array;

    /**
     * The values of the meta the meta schemas of the model define, keyed by meta key, serialized, falling back to
     * their defaults.
     *
     * @return array<string, mixed>
     */
    public function metaValues(): array
    {
        $group = MetaFacade::group($this->metaLocations());

        return $group->serialize(collect($group->getChildFields())
            ->mapWithKeys(fn (Field $field): array => [$field->name => $field->retrieve($this)])
            ->all());
    }

    /**
     * Store the given values of the meta the meta schemas of the model define, serialized, owned by the owner of the schema,
     * forgetting empty ones and ignoring values no schema defines.
     *
     * @param  array<string, mixed>  $values
     */
    public function saveMeta(array $values): void
    {
        $holders = array_intersect_key(MetaFacade::holders($this->metaLocations()), $values);

        foreach ($holders as $key => ['component' => $component, 'owner' => $owner]) {
            $component->store($this, $component->serialize($values[$key]), $owner);
        }
    }

    /**
     * Get the value of the meta, loading all meta of the model on first use, unless eager loaded.
     */
    public function getMeta(string $key, mixed $default = null): mixed
    {
        return $this->meta->firstWhere('key', $key)?->value ?? $default;
    }

    public function hasMeta(string $key): bool
    {
        return $this->meta->contains('key', $key);
    }

    public function setMeta(string $key, mixed $value, string $owner): void
    {
        if ($value === null || $value === []) {
            $this->forgetMeta($key);

            return;
        }

        $this->meta()->updateOrCreate(['key' => $key], ['value' => $value, 'owner' => $owner]);
        $this->unsetRelation('meta');
    }

    /**
     * Forget the meta, deleting it through the model, so its `deleted` listeners run.
     */
    public function forgetMeta(string $key): int
    {
        $this->unsetRelation('meta');

        $meta = $this->meta()->where('key', $key)->get();
        $meta->each->delete();

        return $meta->count();
    }

    /**
     * Scope to models having the given meta, optionally with a value matching the given comparison.
     */
    #[Scope]
    protected function whereMeta(Builder $query, string $key, mixed $operator = null, mixed $value = null): void
    {
        $hasComparison = func_num_args() > 2;

        [$value, $operator] = $query->getQuery()->prepareValueAndOperator($value, $operator, func_num_args() === 3);

        $query->whereHas('meta', fn (Builder $query) => $query
            ->where('key', $key)
            ->when($hasComparison, fn (Builder $query) => $query->whereValue($operator, $value)));
    }

    /**
     * Scope to models having the given meta with a value that is or contains the given value.
     */
    #[Scope]
    protected function whereMetaContains(Builder $query, string $key, mixed $value): void
    {
        $query->whereHas('meta', fn (Builder $query) => $query
            ->where('key', $key)
            // Qualified, as SQLite would resolve a bare "value" to the json_each() column.
            ->whereJsonContains($query->qualifyColumn('value'), $value));
    }
}
