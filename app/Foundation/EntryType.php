<?php

namespace App\Foundation;

use App\Models\Entry;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class EntryType extends Type
{
    protected string $model = Entry::class;

    protected string $label = 'Entry type';

    /**
     * The `can` ability allows managing the entries of the type, which the dashboard lists and edits with the
     * `listing` and `editor` Livewire page components, like the file library. The dashboard menu links to the listing
     * at its top level, or under the item keyed by `menu_parent`, like `appearance` for layouts, at `menu_position`, entry types
     * of the same position by key. At the top level, its sub-menu has shortcuts to the listing and to adding an entry, unless
     * `menu_entry_shortcuts` turns them off, like for menus, which are listed and added on the same page. Without `api`, the
     * JSON API leaves the entries of the type out. It writes the entries of the others with the fields of the entry editor,
     * unless they have routes of their own, like files and menus, whose content is not made of blocks, which their models
     * show in the API through the `api.entry.{type}` filter.
     *
     * @param  array{name?: string, slug?: string, icon?: string, can?: string, listing?: string, editor?: string, menu_parent?: string, menu_position?: int, menu_entry_shortcuts?: bool, api?: bool, model?: class-string<Entry>}  $config
     */
    protected function attributes(string $key, array $config): array
    {
        return [
            'name' => $config['name'] ?? Str::headline($key),
            'slug' => $config['slug'] ?? Str::plural($key),
            'icon' => $config['icon'] ?? 'lucide-file-text',
            'can' => $config['can'] ?? 'entries.manage',
            'listing' => $config['listing'] ?? 'pages::dashboard.entries',
            'editor' => $config['editor'] ?? 'pages::dashboard.entry',
            'menu_parent' => $config['menu_parent'] ?? null,
            'menu_position' => $config['menu_position'] ?? 10,
            'menu_entry_shortcuts' => $config['menu_entry_shortcuts'] ?? true,
            'api' => $config['api'] ?? true,
        ];
    }

    /**
     * The entry types served on the site, leaving out internal ones, like layouts and files.
     *
     * @return Collection<string, array<string, mixed>>
     */
    public function withoutInternal(): Collection
    {
        return $this->list()->reject(fn (array $entryType): bool => (new $entryType['model'])->isInternal());
    }

    /**
     * The editor locations of the entry types served on the site, for metaboxes shown in their editors only.
     *
     * @return list<string>
     */
    public function withoutInternalLocations(): array
    {
        return $this->withoutInternal()->map(fn (array $entryType): string => "entry.{$entryType['key']}")->values()->all();
    }
}
