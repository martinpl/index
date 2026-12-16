<?php

namespace App\Entries;

use App\Enums\EntryStatus;
use App\Facades\Filter;
use App\Facades\Menus;
use App\Models\Entry;
use App\Rules\SafeUrl;
use Database\Factories\MenuFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Links to the pages of the site and beyond, shown by blocks of the theme like a navbar, kept as an entry with its items
 * as its content.
 * Each item is a link with its `label` and `url`, or an `entry` ID, leading to the entry and labeled with its name unless
 * given a `label`, so it follows the entry when its slug changes. Items nest their `children`, like a submenu.
 *
 * The theme and plugins add menus, which the site shows as they were added until users save them with their edits,
 * as menus of the same slug, and reset them by deleting those. Users add menus of their own too, which they delete.
 * Menus have the `internal` status, so they are not served as pages, and are listed and edited in a single page,
 * switching between them.
 *
 * @property list<array{label?: string|null, url?: string|null, entry?: int|null, children?: list<array<string, mixed>>}>|null $content
 */
#[UseFactory(MenuFactory::class)]
class Menu extends Entry
{
    public static string $type = 'menu';

    protected $attributes = [
        'status' => EntryStatus::Internal->value,
        'order' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [...parent::casts(), 'content' => 'json'];
    }

    /**
     * Listed at the top level of the dashboard menu, after the sections, without a sub-menu, by those who may manage the themes
     * of the site, in the editor of their items, which opens the first menu of the site and switches to the others or a new one.
     *
     * @return array{name?: string, slug?: string, icon?: string, can?: string, listing?: string, editor?: string, menu_position?: int, menu_entry_shortcuts?: bool}
     */
    public static function config(): array
    {
        return [
            'icon' => 'lucide-list-tree',
            'can' => 'themes.manage',
            'listing' => 'pages::dashboard.menu',
            'editor' => 'pages::dashboard.menu',
            'menu_position' => 40,
            'menu_entry_shortcuts' => false,
        ];
    }

    /**
     * Give menus in the JSON API their items as the site shows them, or as the menu stores them when the request asks for
     * them with `content=structure`.
     */
    public static function registered(): void
    {
        Filter::add('api.entry.'.static::$type, fn (array $data, Menu $menu, Request $request): array => [
            ...$data,
            'content' => $request->query('content') === 'structure' ? $menu->content ?? [] : $menu->items(),
        ]);
    }

    protected static function booted(): void
    {
        parent::booted();

        // Replaces the scope to published entries, as menus are internal entries.
        static::addGlobalScope('published', function (Builder $query): void {
            $query->where($query->qualifyColumn('status'), EntryStatus::Internal);
        });
    }

    /**
     * The menus of the site keyed by slug: the ones added by the theme and plugins, in the order they were added and
     * as they were added unless saved with edits, followed by the ones added by users, by name.
     *
     * @return Collection<string, Menu>
     */
    public static function available(): Collection
    {
        $saved = static::query()->orderBy('name')->get()->keyBy('slug');

        return Menus::list()
            ->map(fn (array $menu, string $key): Menu => $saved[$key] ?? Menus::make($key))
            ->union($saved);
    }

    /**
     * The menu with the given slug: the one saved with it, or the one added by the theme or a plugin, or null for none.
     */
    public static function named(mixed $slug): ?Menu
    {
        return is_string($slug) && filled($slug) ? static::query()->firstWhere('slug', $slug) ?? Menus::make($slug) : null;
    }

    /**
     * The items of the menu to show on the site, nested under their parents. Items leading to an entry lead to its URL,
     * labeled with its name unless given a label, while the items leading to an entry that is not published,
     * and the links missing a label or leading to a URL the site may not link to, are left out with their children.
     *
     * @return list<array{label: string, url: string, children: list<array<string, mixed>>}>
     */
    public function items(): array
    {
        $items = is_array($this->content) ? $this->content : [];
        $ids = $this->entryIds($items);

        $entries = $ids === [] ? collect() : Entry::query()->whereKey($ids)->get()->keyBy('id');

        return $this->resolve($items, $entries);
    }

    /**
     * The IDs of the entries the given items and their children lead to.
     *
     * @param  array<mixed>  $items
     * @return list<int>
     */
    protected function entryIds(array $items): array
    {
        $ids = [];

        foreach ($items as $item) {
            if (is_array($item)) {
                if (is_numeric($item['entry'] ?? null)) {
                    $ids[] = (int) $item['entry'];
                }

                array_push($ids, ...$this->entryIds(is_array($item['children'] ?? null) ? $item['children'] : []));
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param  array<mixed>  $items
     * @param  Collection<int, Entry>  $entries  The published entries the items lead to, keyed by ID.
     * @return list<array{label: string, url: string, children: list<array<string, mixed>>}>
     */
    protected function resolve(array $items, Collection $entries): array
    {
        $resolved = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $label = is_string($item['label'] ?? null) && filled($item['label']) ? $item['label'] : null;

            if (array_key_exists('entry', $item)) {
                if (! ($entry = $entries[(int) $item['entry']] ?? null) || is_null($url = $entry->url())) {
                    continue;
                }

                $label ??= $entry->name;
            } else {
                $url = $item['url'] ?? null;

                if (is_null($label) || ! SafeUrl::allows($url)) {
                    continue;
                }
            }

            $resolved[] = [
                'label' => $label,
                'url' => $url,
                'children' => $this->resolve(is_array($item['children'] ?? null) ? $item['children'] : [], $entries),
            ];
        }

        return $resolved;
    }

    /**
     * Determine if the menu was added by the theme or a plugin and saved with edits, which resetting it discards.
     */
    public function isEdited(): bool
    {
        return $this->exists && ! $this->trashed() && Menus::has($this->slug);
    }

    /**
     * The URL editing the menu, which for a menu added by the theme or a plugin, without edits yet,
     * starts a new menu from it.
     */
    public function editUrl(): string
    {
        return $this->exists
            ? route('dashboard.entries.edit', [static::$type, $this])
            : route('dashboard.entries.create', ['type' => static::$type, 'from' => $this->slug]);
    }

    /**
     * Discard the edits of the menu added by the theme or a plugin, so the site shows it as it was added again.
     */
    public function reset(): ?bool
    {
        return $this->forceDelete();
    }
}
