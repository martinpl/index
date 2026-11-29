<?php

namespace App\Foundation;

use App\Entries\Menu;
use Closure;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The menus added by the theme and plugins, like a main one shown by the navbar, keyed by their slug. The site shows them
 * as they were added until users save them with their edits, as menus of the same slug.
 */
class Menus
{
    /**
     * @var array<string, array{key: string, name: string, items: Closure|list<array<string, mixed>>, owner: string}>
     */
    protected array $menus = [];

    /**
     * Register a menu of the given items, each a link with its `label` and `url`, or an `entry` ID with an optional
     * `label` replacing the name of the entry, nesting its `children`.
     *
     * @param  array{name?: string, items?: list<array<string, mixed>>|Closure(): list<array<string, mixed>>}  $config
     * @param  string  $owner  Same format as the data owner column, e.g. `core` or `themes/howdy`.
     */
    public function register(string $key, array $config, string $owner): void
    {
        if ($existing = $this->get($key)) {
            throw new DomainException("Menu [$key] is already registered by [{$existing['owner']}].");
        }

        $this->menus[$key] = [
            'key' => $key,
            'name' => $config['name'] ?? Str::headline($key),
            'items' => $config['items'] ?? [],
            'owner' => $owner,
        ];
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->menus);
    }

    /**
     * @return array{key: string, name: string, items: Closure|list<array<string, mixed>>, owner: string}|null
     */
    public function get(string $key): ?array
    {
        return $this->menus[$key] ?? null;
    }

    /**
     * The menus in the order they were registered.
     *
     * @return Collection<string, array{key: string, name: string, items: Closure|list<array<string, mixed>>, owner: string}>
     */
    public function list(): Collection
    {
        return collect($this->menus);
    }

    /**
     * A new, unsaved menu entry made of the registered menu, showing it until users save it with their edits,
     * or null when it is not registered.
     */
    public function make(string $key): ?Menu
    {
        if (! $menu = $this->get($key)) {
            return null;
        }

        return new Menu([
            'slug' => $key,
            'name' => __($menu['name']),
            'content' => value($menu['items']),
            'owner' => $menu['owner'],
        ]);
    }
}
