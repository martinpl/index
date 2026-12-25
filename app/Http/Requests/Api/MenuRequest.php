<?php

namespace App\Http\Requests\Api;

use App\Entries\Menu;
use App\Enums\EntryStatus;
use App\Facades\EntryType;
use App\Models\Entry;
use App\Rules\SafeUrl;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Adds or updates a menu through the JSON API, with its items nested like the menu stores them, validated like the menu editor
 * validates them. Each item is a link with its `label` and `url`, or an `entry` ID, labeled with the entry's name unless given
 * a `label`, nesting its `children`. An update only changes what it gives.
 */
class MenuRequest extends FormRequest
{
    private ?Menu $menu = null;

    public function authorize(): bool
    {
        return $this->user()->can(EntryType::get(Menu::$type)['can']);
    }

    /**
     * The menu being updated, or null when one is being added.
     */
    public function menu(): ?Menu
    {
        if (is_null($this->route('menu'))) {
            return null;
        }

        return $this->menu ??= Menu::query()->whereKey($this->route('menu'))->firstOrFail();
    }

    /**
     * The given items as the menu stores them, the label of an item leading to an entry being null unless given, or null
     * when no items are given.
     *
     * @return list<array{label: string|null, url?: string, entry?: int, children: list<array<string, mixed>>}>|null
     */
    public function items(): ?array
    {
        return $this->has('items') ? $this->stored($this->validated('items')) : null;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $menu = $this->menu();

        return [
            'name' => [$menu ? 'sometimes' : 'required', 'string', 'max:255'],
            'slug' => ['sometimes', 'nullable', 'alpha_dash', 'lowercase', 'max:255', Rule::unique(Entry::class, 'slug')->where('type', Menu::$type)->ignore($menu)],
            'items' => ['sometimes', 'list'],
            ...$this->itemRules($this->input('items'), 'items'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $attributes = [];

        foreach (array_keys($this->itemRules($this->input('items'), 'items')) as $key) {
            $name = match (Str::afterLast($key, '.')) {
                'label' => __('label'),
                'url' => __('URL'),
                'entry' => __('entry'),
                default => null,
            };

            if (is_string($name)) {
                $attributes[$key] = $name;
            }
        }

        return $attributes;
    }

    /**
     * The rules of the given items under the given path, and of their children, as deep as they are nested.
     *
     * @return array<string, list<mixed>>
     */
    protected function itemRules(mixed $items, string $path): array
    {
        $rules = [];

        foreach (is_array($items) ? $items : [] as $index => $item) {
            $itemPath = "$path.$index";

            $rules = [
                ...$rules,
                $itemPath => ['array:label,url,entry,children'],
                "$itemPath.label" => ["required_without:$itemPath.entry", 'nullable', 'string', 'max:255'],
                "$itemPath.url" => ["required_without:$itemPath.entry", 'nullable', 'string', 'max:2048', new SafeUrl],
                // Entries that are drafts stay in the menu, shown once they are published.
                "$itemPath.entry" => ['nullable', 'integer', Rule::exists(Entry::class, 'id')->whereNot('status', EntryStatus::Trash)->whereNotIn('type', EntryType::internal()->keys()->all())],
                "$itemPath.children" => ['sometimes', 'list'],
                ...$this->itemRules(is_array($item) ? $item['children'] ?? null : null, "$itemPath.children"),
            ];
        }

        return $rules;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array{label: string|null, url?: string, entry?: int, children: list<array<string, mixed>>}>
     */
    protected function stored(array $items): array
    {
        return array_map(fn (array $item): array => [
            ...filled($item['entry'] ?? null)
                ? ['entry' => (int) $item['entry'], 'label' => filled($item['label'] ?? null) ? $item['label'] : null]
                : ['label' => $item['label'], 'url' => $item['url']],
            'children' => $this->stored($item['children'] ?? []),
        ], $items);
    }
}
