<?php

namespace App\Foundation;

use App\Schema\Component;
use App\Schema\Field;
use App\Schema\Group;
use Closure;
use DomainException;
use Illuminate\Support\Collection;

/**
 * The schemas of the meta of the models, like the thumbnail of entries, which core, the theme and plugins add. Forms show them,
 * and the JSON API gives and takes the meta they define. Meta no schema defines, like the roles of users, stays private.
 */
class Meta
{
    /**
     * @var array<string, array{key: string, schema: Closure(): list<Component>, location: list<string>, position: int, owner: string}>
     */
    protected array $schemas = [];

    /**
     * Register a schema defining meta of the models of the given location, or any of a list of them: `entry` for every entry,
     * `entry.{type}` for the ones of a type, `feature.{feature}` for the ones of the entry types supporting a feature, `term`,
     * `term.{type}` or `user`, see `metaLocations()` of the models. Forms show the schemas by `position`. Besides fields, whose
     * values are stored as meta named after them, a schema may arrange them, like in a collapsible, and show views of its own.
     *
     * @param  array{schema: Closure(): list<Component>, location?: string|list<string>, position?: int}  $config
     * @param  string  $owner  Same format as the data owner column, e.g. `core` or `plugins/blog`, owning the meta too.
     *
     * @throws DomainException When the key is already registered.
     */
    public function register(string $key, array $config, string $owner): void
    {
        if ($existing = $this->get($key)) {
            throw new DomainException("Meta [$key] is already registered by [{$existing['owner']}].");
        }

        $this->schemas[$key] = [
            'key' => $key,
            'schema' => $config['schema'],
            'location' => (array) ($config['location'] ?? 'entry'),
            'position' => $config['position'] ?? 10,
            'owner' => $owner,
        ];
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->schemas);
    }

    /**
     * @return array{key: string, schema: Closure(): list<Component>, location: list<string>, position: int, owner: string}|null
     */
    public function get(string $key): ?array
    {
        return $this->schemas[$key] ?? null;
    }

    /**
     * @return Collection<string, array{key: string, schema: Closure(): list<Component>, location: list<string>, position: int, owner: string}>
     */
    public function list(): Collection
    {
        return collect($this->schemas)->sortBy('position');
    }

    /**
     * The schemas of any of the locations as one, by position, grouped under `meta`.
     *
     * @param  list<string>  $locations
     */
    public function group(array $locations): Group
    {
        return Group::make('meta')->schema(array_merge(...$this->at($locations)->values()->map(fn (array $schema): array => ($schema['schema'])())->all()));
    }

    /**
     * The components holding the values of the meta in the visible schemas of any of the locations, keyed by meta key, each with
     * the owner of the meta. Of schemas defining the same meta, the first holds it.
     *
     * @param  list<string>  $locations
     * @return array<string, array{component: Field, owner: string}>
     */
    public function holders(array $locations): array
    {
        $holders = [];

        foreach ($this->at($locations) as $schema) {
            foreach (Group::make('meta')->schema($schema['schema'])->getChildFields() as $component) {
                $holders[$component->name] ??= ['component' => $component, 'owner' => $schema['owner']];
            }
        }

        return $holders;
    }

    /**
     * @param  list<string>  $locations
     * @return Collection<string, array{key: string, schema: Closure(): list<Component>, location: list<string>, position: int, owner: string}>
     */
    protected function at(array $locations): Collection
    {
        return $this->list()->filter(fn (array $schema): bool => array_intersect($schema['location'], $locations) !== []);
    }
}
