<?php

namespace App\Foundation;

use App\Enums\EntryStatus;
use App\Enums\EntryStatusContract;
use App\Facades\EntryFeature;
use App\Facades\Meta;
use App\Models\Entry;
use Closure;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class EntryType extends Type
{
    /**
     * @var class-string<Entry>
     */
    protected string $model = Entry::class;

    protected string $label = 'Entry type';

    /**
     * The statuses of the entries of the types without statuses of their own.
     */
    const DEFAULT_STATUSES = [EntryStatus::Draft, EntryStatus::Publish];

    /**
     * The features turned on, with their options, and off, with `false`, for entry types after their config, keyed by
     * entry type, which may be registered later, like by another plugin.
     *
     * @var array<string, array<string, array<string, mixed>|false>>
     */
    protected array $addedFeatures = [];

    /**
     * The statuses added to those entry types list in their config, keyed by entry type, which may be registered later.
     *
     * @var array<string, list<EntryStatusContract>>
     */
    protected array $addedStatuses = [];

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
     * `['thumbnail' => false]`. `statuses` is the enum of the statuses its entries are given, starting with
     * the first one, like `TicketStatus::class`, or a list of its cases: drafts and published ones by default, and none for
     * internal entries, which stay internal. The enum implements `EntryStatusContract`, whose config names the statuses, and tells which
     * ones of internal entries the site shows, like approved comments, while it only shows the published ones of the others.
     * The entry editor offers them, and the JSON API sets and filters the entries by them, while the listing only has tabs for
     * published entries and drafts, which the `entries.{type}.tabs` filter changes. The entries of a `hierarchical` type may
     * be given a parent in the editor, like pages, whose path theirs then starts with.
     *
     * @param  array{name?: string, slug?: string, icon?: string, can?: string, listing?: string, editor?: string|null, menu_parent?: string, menu_position?: int, menu_badge?: Closure(): int, api?: bool, hierarchical?: bool, features?: array<int|string, string|bool|array<string, mixed>>, statuses?: class-string<EntryStatusContract>|list<EntryStatusContract>, model?: class-string<Entry>}  $config
     */
    protected function attributes(string $key, array $config): array
    {
        $model = $config['model'] ?? $this->model;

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
            'hierarchical' => $config['hierarchical'] ?? false,
            'features' => [...$model::defaultFeatures(), ...$config['features'] ?? []],
            'statuses' => $this->statusCases($config['statuses'] ?? ($model::isInternal() ? [] : self::DEFAULT_STATUSES)),
        ];
    }

    /**
     * Register the meta schema of the model of the entry type, shown right after the attributes of the entry.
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
     * Add a status to those of the entry type, like a plugin letting users archive pages. The entry type may be registered later.
     *
     * @throws DomainException When the status is reserved.
     */
    public function addStatus(string $key, EntryStatusContract $status): void
    {
        $this->addedStatuses[$key] = [...$this->addedStatuses[$key] ?? [], ...$this->statusCases([$status])];
    }

    /**
     * The cases of an enum of statuses, or the listed ones. Any entry may be trashed, and internal ones stay internal, so
     * entry types do not list those statuses.
     *
     * @param  class-string<EntryStatusContract>|list<EntryStatusContract>  $statuses
     * @return list<EntryStatusContract>
     *
     * @throws DomainException When a status is reserved.
     */
    protected function statusCases(string|array $statuses): array
    {
        $statuses = is_string($statuses) ? $statuses::cases() : $statuses;

        foreach ($statuses as $status) {
            if (in_array($status->value, [EntryStatus::Trash->value, EntryStatus::Internal->value], true)) {
                throw new DomainException("Entry status [$status->value] is reserved.");
            }
        }

        return $statuses;
    }

    /**
     * The statuses the entries of the type are given, besides the trash, keyed by their key, or none for internal entries
     * staying internal.
     *
     * @return Collection<string, array{status: EntryStatusContract, key: string, name: string, public: bool}>
     */
    public function statuses(string $key): Collection
    {
        return collect([...$this->get($key)['statuses'] ?? self::DEFAULT_STATUSES, ...$this->addedStatuses[$key] ?? []])
            ->map(function (EntryStatusContract $status): array {
                $config = $status->config();

                return [
                    'status' => $status,
                    'key' => (string) $status->value,
                    'name' => $config['name'] ?? Str::headline($status->name),
                    'public' => $config['public'] ?? false,
                ];
            })
            ->keyBy('key');
    }

    /**
     * The status with the given key as the entries of the type give it, or the key when it is unknown.
     */
    public function status(string $key, string $status): EntryStatusContract|string
    {
        return $this->statuses($key)[$status]['status'] ?? EntryStatus::tryFrom($status) ?? $status;
    }

    /**
     * The status the entries of the type start with, the first of its statuses.
     */
    public function defaultStatus(string $key): EntryStatusContract
    {
        return $this->statuses($key)->first()['status'] ?? EntryStatus::Internal;
    }

    /**
     * The keys of the statuses of the entries of the type that the site shows.
     *
     * @return list<string>
     */
    public function publicStatuses(string $key): array
    {
        return ($this->get($key)['model'] ?? $this->model)::publicStatuses();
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
     * The entry types used by the site without being its content, like layouts and files.
     *
     * @return Collection<string, array<string, mixed>>
     */
    public function internal(): Collection
    {
        return $this->list()->reject($this->isContent(...));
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
        return ! $entryType['model']::isInternal();
    }
}
