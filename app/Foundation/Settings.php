<?php

namespace App\Foundation;

use App\Facades\Filter;
use App\Models\Setting;
use App\Schema\Component;
use App\Schema\Field;
use Closure;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class Settings
{
    /**
     * @var array<string, array{key: string, title: string, page_title: string, schema: Closure(): list<Component>, can: string|null, parent: string, position: int, autoload: bool, owner: string}>
     */
    protected array $pages = [];

    /**
     * Register a settings page whose fields are stored as settings named after each field.
     *
     * @param  array{title?: string, page_title?: string, schema: Closure(): list<Component>, can?: string|null, parent?: string, position?: int, autoload?: bool}  $config  The `title` labels the menu item, the `page_title` heads the page, `autoload` turns on for settings read on most requests.
     * @param  string  $owner  Same format as the data owner column, e.g. `core` or `plugins/blog`.
     */
    public function register(string $key, array $config, string $owner): void
    {
        if ($existing = $this->get($key)) {
            throw new DomainException("Settings page [$key] is already registered by [{$existing['owner']}].");
        }

        $this->pages[$key] = [
            'key' => $key,
            'title' => $title = $config['title'] ?? Str::headline($key),
            'page_title' => $config['page_title'] ?? $title,
            'schema' => $config['schema'],
            'can' => $config['can'] ?? null,
            'parent' => $config['parent'] ?? 'settings',
            'position' => $config['position'] ?? 10,
            'autoload' => $config['autoload'] ?? false,
            'owner' => $owner,
        ];
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->pages);
    }

    public function get(string $key): ?array
    {
        return $this->pages[$key] ?? null;
    }

    /**
     * @return Collection<string, array{key: string, title: string, page_title: string, schema: Closure(): list<Component>, can: string|null, parent: string, position: int, autoload: bool, owner: string}>
     */
    public function list(): Collection
    {
        return collect($this->pages)->sortBy('position');
    }

    /**
     * The visible components of the page, which plugins may change through the `settings.{key}.schema` filter, naming
     * themselves the `owner()` of the fields they add.
     *
     * @return list<Component>
     */
    public function schema(string $key): array
    {
        $schema = Filter::apply("settings.$key.schema", ($this->pages[$key]['schema'])(), $key);

        return array_values(array_filter($schema, fn (Component $component): bool => $component->isVisible()));
    }

    /**
     * The visible fields holding the values of the page, each stored as the setting of its name.
     *
     * @return list<Field>
     */
    public function fields(string $key): array
    {
        return array_merge(...array_map(fn (Component $component): array => $component->getFields(), $this->schema($key)));
    }

    /**
     * The key of the page whose visible field stores the setting of the given key, or null when no page stores it.
     */
    public function pageFor(string $setting): ?string
    {
        return $this->list()->keys()->first(fn (string $key): bool => collect($this->fields($key))->contains('name', $setting));
    }

    /**
     * The visible field of any page storing the setting of the given key, or null when no page stores it.
     */
    public function fieldFor(string $setting): ?Field
    {
        $page = $this->pageFor($setting);

        return $page ? collect($this->fields($page))->firstWhere('name', $setting) : null;
    }

    public function allows(string $key): bool
    {
        $can = $this->pages[$key]['can'] ?? null;

        return is_null($can) || Gate::allows($can);
    }

    /**
     * The stored values of the page, keyed by field name, falling back to each field's default.
     *
     * @return array<string, mixed>
     */
    public function values(string $key): array
    {
        return collect($this->fields($key))
            ->mapWithKeys(fn (Field $field): array => [$field->name => $field->cast(Setting::get($field->name, $field->getDefault()))])
            ->all();
    }

    /**
     * Store the given values of the page, forgetting empty ones and ignoring any value the page has no field for.
     * The settings are owned by the owner of their field, or else the one of the page.
     *
     * @param  array<string, mixed>  $values
     */
    public function save(string $key, array $values): void
    {
        foreach ($this->fields($key) as $field) {
            $value = $field->serialize($values[$field->name] ?? null);

            Setting::set($field->name, $value, $field->getOwner() ?? $this->pages[$key]['owner'], $this->pages[$key]['autoload']);
        }
    }
}
