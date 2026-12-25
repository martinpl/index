<?php

namespace App\Foundation;

use App\Facades\EntryFeature;
use App\Facades\Meta;
use App\Models\Entry;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class EntryType extends Type
{
    protected string $model = Entry::class;

    protected string $label = 'Entry type';

    /**
     * The features turned on, with their options, and off, with `false`, for entry types after their config, keyed by
     * entry type, which may be registered later, like by another plugin.
     *
     * @var array<string, array<string, array<string, mixed>|false>>
     */
    protected array $addedFeatures = [];

    /**
     * The `can` ability allows managing the entries of the type, which the dashboard lists and edits with the `listing` and
     * `editor` Livewire page components, like the file library, while without an `editor`, like comments, its entries are
     * neither added nor edited in the dashboard. The dashboard menu links to the listing at its top level, or under the item
     * keyed by `menu_parent`, like `appearance` for layouts, at `menu_position`, entry types of the same position by key, with
     * the number `menu_badge` returns beside it, like that of the pending comments. At the top level, its sub-menu has
     * shortcuts to the listing and to adding an entry, when its editor is a page of its own, unlike for menus, which are listed
     * and added on the same page. Without `api`, the JSON API leaves the entries of the type out. It writes the entries of the
     * others with the fields of the entry editor, unless they have routes of their own, like files and menus, whose content is
     * not made of blocks, which their models show in the API through the `api.entry.{type}` filter. `features` turns entry
     * features on, by key, or with the options they are changed to, keyed by the feature, like
     * `['comments', 'feed' => ['limit' => 20]]`, over the default features of its model, and off with `false`, like
     * `['thumbnail' => false]`.
     *
     * @param  array{name?: string, slug?: string, icon?: string, can?: string, listing?: string, editor?: string|null, menu_parent?: string, menu_position?: int, menu_badge?: Closure(): int, api?: bool, features?: array<int|string, string|bool|array<string, mixed>>, model?: class-string<Entry>}  $config
     */
    protected function attributes(string $key, array $config): array
    {
        return [
            'name' => $config['name'] ?? Str::headline($key),
            'slug' => $config['slug'] ?? Str::plural($key),
            'icon' => $config['icon'] ?? 'lucide-file-text',
            'can' => $config['can'] ?? 'entries.manage',
            'listing' => $config['listing'] ?? 'pages::dashboard.entries',
            'editor' => array_key_exists('editor', $config) ? $config['editor'] : 'pages::dashboard.entry',
            'menu_parent' => $config['menu_parent'] ?? null,
            'menu_position' => $config['menu_position'] ?? 10,
            'menu_badge' => $config['menu_badge'] ?? null,
            'api' => $config['api'] ?? true,
            'features' => [...($config['model'] ?? $this->model)::defaultFeatures(), ...$config['features'] ?? []],
        ];
    }

    /**
     * Register the meta schema of the model of the entry type, shown before the other ones.
     *
     * @param  array{key: string, model: class-string<Entry>, owner: string}  $type
     */
    protected function registered(array $type): void
    {
        Meta::register("entry.{$type['key']}", [
            'schema' => $type['model']::schema(...),
            'location' => "entry.{$type['key']}",
            'position' => 0,
        ], $type['owner']);
    }

    /**
     * Determine if the entry type supports the feature, which its model or config turns on, unless it is turned off.
     */
    public function hasFeature(string $key, string $feature): bool
    {
        return ! is_null($this->feature($key, $feature));
    }

    /**
     * The options of the feature for the entry type, its own over the default ones, or null when it does not support it:
     * the features of the entry type are on when listed, like `'feed'`, or keyed with `true` or options, like
     * `'feed' => ['limit' => 20]`, and off when keyed with `false`.
     *
     * @return array<string, mixed>|null
     */
    public function feature(string $key, string $feature): ?array
    {
        if (! $entryType = $this->get($key)) {
            return null;
        }

        $features = $entryType['features'];
        $options = $this->addedFeatures[$key][$feature] ?? $features[$feature] ?? in_array($feature, $features, true);

        if ($options === false) {
            return null;
        }

        return [...EntryFeature::get($feature)['options'] ?? [], ...$options === true ? [] : $options];
    }

    /**
     * The features the entry type supports, keyed and sorted by their key, with their options.
     *
     * @return array<string, array<string, mixed>>
     */
    public function features(string $key): array
    {
        return collect($this->get($key)['features'] ?? [])
            ->map(fn (mixed $options, int|string $feature): string => is_int($feature) ? $options : $feature)
            ->merge(array_keys($this->addedFeatures[$key] ?? []))
            ->unique()
            ->sort()
            ->mapWithKeys(fn (string $feature): array => [$feature => $this->feature($key, $feature)])
            ->reject(fn (?array $options): bool => is_null($options))
            ->all();
    }

    /**
     * Turn the feature on for the entry type, with the options it is changed to, over its config, like a plugin adding
     * comments to pages. The entry type may be registered later.
     *
     * @param  array<string, mixed>  $options
     */
    public function addFeature(string $key, string $feature, array $options = []): void
    {
        $this->addedFeatures[$key][$feature] = $options;
    }

    /**
     * Turn the feature off for the entry type, over its config, even when its model turns it on by default.
     */
    public function removeFeature(string $key, string $feature): void
    {
        $this->addedFeatures[$key][$feature] = false;
    }

    /**
     * The entry types supporting the feature.
     *
     * @return Collection<string, array<string, mixed>>
     */
    public function withFeature(string $feature): Collection
    {
        return $this->list()->filter(fn (array $entryType): bool => $this->hasFeature($entryType['key'], $feature));
    }

    /**
     * The locations of the meta schemas of the entries of the type: the ones of every entry, of the type and of the features
     * it supports, see `Meta::register()`.
     *
     * @return list<string>
     */
    public function metaLocations(string $key): array
    {
        return ['entry', "entry.$key", ...array_map(fn (string $feature): string => "feature.$feature", array_keys($this->features($key)))];
    }

    /**
     * The entry type with an RSS feed at the given path, like `posts.rss`, or null when no entry type has one there.
     *
     * @return array<string, mixed>|null
     */
    public function forFeedPath(string $path): ?array
    {
        return $this->withFeature('feed')->first(fn (array $entryType): bool => $this->feedPath($entryType['key']) === $path);
    }

    /**
     * The path of the RSS feed of the entry type: its slug with the `.rss` extension, like `posts.rss`, or its plural key
     * for entry types at the root of the site, like `pages.rss`. Entry slugs have no dots, so no entry is ever there.
     */
    public function feedPath(string $key): string
    {
        return ($this->get($key)['slug'] ?: Str::plural($key)).'.rss';
    }

    /**
     * The entry types served on the site, leaving out internal ones, like layouts and files.
     *
     * @return Collection<string, array<string, mixed>>
     */
    public function withoutInternal(): Collection
    {
        return $this->list()->filter($this->isContent(...));
    }

    /**
     * Determine if the entry type is a content one, which the site serves, unlike internal ones, used by the site without
     * being its content, like layouts and files.
     *
     * @param  array<string, mixed>  $entryType
     */
    public function isContent(array $entryType): bool
    {
        return ! (new $entryType['model'])->isInternal();
    }
}
