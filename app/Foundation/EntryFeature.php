<?php

namespace App\Foundation;

use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The features entry types support, like a thumbnail or an RSS feed, which core, the theme and plugins add, with their options.
 * The models of entry types turn features on by default, and their `features` config turns them on and off, changing
 * their options.
 */
class EntryFeature
{
    /**
     * @var array<string, array{key: string, name: string, options: array<string, mixed>, owner: string}>
     */
    protected array $features = [];

    /**
     * @param  string  $key  Lowercase words of letters and digits joined by dashes, like `comments`.
     * @param  array{name?: string, options?: array<string, mixed>}  $config
     * @param  string  $owner  Same format as the data owner column, e.g. `core` or `plugins/blog`.
     *
     * @throws DomainException When the key is not valid or already registered.
     */
    public function register(string $key, array $config, string $owner): void
    {
        if (! preg_match('/^[a-z][a-z0-9]*(-[a-z0-9]+)*$/', $key)) {
            throw new DomainException("Entry feature [$key] must be lowercase words of letters and digits joined by dashes, like [page-attributes].");
        }

        if ($existing = $this->get($key)) {
            throw new DomainException("Entry feature [$key] is already registered by [{$existing['owner']}].");
        }

        $this->features[$key] = [
            'key' => $key,
            'name' => $config['name'] ?? Str::headline($key),
            'options' => $config['options'] ?? [],
            'owner' => $owner,
        ];
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->features);
    }

    /**
     * @return array{key: string, name: string, options: array<string, mixed>, owner: string}|null
     */
    public function get(string $key): ?array
    {
        return $this->features[$key] ?? null;
    }

    /**
     * @return Collection<string, array{key: string, name: string, options: array<string, mixed>, owner: string}>
     */
    public function list(): Collection
    {
        return collect($this->features)->sortKeys();
    }
}
