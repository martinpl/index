<?php

namespace App\Foundation;

use App\Facades\Action;
use Closure;
use DomainException;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

abstract class AdminMenu
{
    /**
     * @var array<string, array{key: string, title: string|Htmlable|Closure|null, url: string|Closure|null, label: string|null, icon: string|null, parent: string|null, position: int, badge: int|Closure|null, can: string|Closure|null, align: string}>
     */
    protected array $items = [];

    /**
     * The action fired with the menu before it is first built, after every package has booted.
     */
    protected string $hook;

    /**
     * Add an item; `icon` is a Blade component name, `can` an ability or a closure receiving the user,
     * and `align` places a top-level item at the `start` or `end`. An item whose title is Htmlable, such as
     * a view, renders its own markup and needs no `url`. An item without a `url` links to its first visible child, so a
     * menu links to its first page whichever pages the user may see, and is hidden when they may see none. An item without
     * a title shows only its icon, so it needs a `label` naming it for assistive technologies. The dashboard menu shows the
     * `badge` of an item beside its title, the number of things waiting for the user there, like pending comments, unless
     * it is zero.
     *
     * @param  array{title?: string|Htmlable|Closure|null, url?: string|Closure|null, label?: string|null, icon?: string|null, parent?: string|null, position?: int, badge?: int|Closure(): int|null, can?: string|Closure|null, align?: 'start'|'end'}  $item
     */
    public function add(string $key, array $item): void
    {
        if ($this->has($key)) {
            throw new DomainException("Menu item [$key] is already registered.");
        }

        $this->items[$key] = [
            'key' => $key,
            'title' => $item['title'] ?? null,
            'url' => $item['url'] ?? null,
            'label' => $item['label'] ?? null,
            'icon' => $item['icon'] ?? null,
            'parent' => $item['parent'] ?? null,
            'position' => $item['position'] ?? 10,
            'badge' => $item['badge'] ?? null,
            'can' => $item['can'] ?? null,
            'align' => $item['align'] ?? 'start',
        ];
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->items);
    }

    public function get(string $key): ?array
    {
        return $this->items[$key] ?? null;
    }

    public function forget(string $key): void
    {
        unset($this->items[$key]);
    }

    /**
     * The items visible to the current user, resolved, sorted by position and nested under their parents.
     *
     * @return Collection<int, array{key: string, title: string|Htmlable|null, url: string|null, label: string|null, icon: string|null, badge: int|null, align: string, active: bool, children: Collection}>
     */
    public function tree(?string $parent = null): Collection
    {
        if (! Action::fired($this->hook)) {
            Action::run($this->hook, $this);
        }

        return collect($this->items)
            ->where('parent', $parent)
            ->filter($this->visible(...))
            ->sortBy('position')
            ->map(function (array $item): array {
                $children = $this->tree($item['key']);
                $url = value($item['url']) ?? $children->first()['url'] ?? null;

                return [
                    'key' => $item['key'],
                    'title' => value($item['title']),
                    'url' => $url,
                    'label' => $item['label'],
                    'icon' => $item['icon'],
                    'badge' => value($item['badge']),
                    'align' => $item['align'],
                    'active' => $url === request()->url(),
                    'children' => $children,
                ];
            })
            ->reject(fn (array $item): bool => is_null($item['url']) && $item['children']->isEmpty() && ! $item['title'] instanceof Htmlable)
            ->values();
    }

    /**
     * @param  array{can: string|Closure|null}  $item
     */
    protected function visible(array $item): bool
    {
        return match (true) {
            is_null($item['can']) => true,
            is_string($item['can']) => Gate::allows($item['can']),
            default => (bool) $item['can'](Auth::user()),
        };
    }
}
