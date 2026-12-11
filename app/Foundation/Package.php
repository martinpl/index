<?php

namespace App\Foundation;

use App\Models\DatabaseNotification;
use App\Models\Entry;
use App\Models\EntryMeta;
use App\Models\Setting;
use App\Models\Site;
use App\Models\Term;
use App\Models\TermMeta;
use App\Models\UserMeta;
use App\Support\SettingCache;
use Composer\Autoload\ClassLoader;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

abstract class Package
{
    /** @var array<string, true> */
    private static array $autoloaded = [];

    protected bool $skipped = false;

    /**
     * The manifests of the installed packages, keyed by their slug, read once until a package is installed or deleted.
     *
     * @var Collection<string, array{slug: string, name: string, version: string|null, description: string|null}>|null
     */
    private ?Collection $installed = null;

    abstract public function isActive(string $name): bool;

    abstract public function deactivate(string $name): void;

    abstract protected function directory(): string;

    /**
     * The installed packages, keyed by their slug, with whether they are active on the current site.
     *
     * @return Collection<string, array{slug: string, name: string, version: string|null, description: string|null, status: string}>
     */
    public function list(): Collection
    {
        return $this->installed()->map(fn (array $package): array => [
            ...$package,
            'status' => $this->isActive($package['slug']) ? 'active' : 'inactive',
        ]);
    }

    public function isInstalled(string $name): bool
    {
        return $this->installed()->has($name);
    }

    /**
     * Read the installed packages again the next time they are listed, once one is installed or deleted.
     */
    public function forgetInstalled(): void
    {
        $this->installed = null;
    }

    /**
     * @return Collection<string, array{slug: string, name: string, version: string|null, description: string|null}>
     */
    protected function installed(): Collection
    {
        if (! File::isDirectory($this->path())) {
            return collect();
        }

        return $this->installed ??= collect(File::directories($this->path()))
            ->map($this->manifest(...))
            ->keyBy('slug')
            ->sortKeys();
    }

    /**
     * Don't boot active packages, e.g. while their dependencies are being scoped.
     */
    public function skip(): void
    {
        $this->skipped = true;
    }

    /**
     * Ask the queue workers of the site to restart once they finish their current job, like `queue:restart` does, as they
     * boot the active plugins and theme only when they start, and would otherwise keep running jobs without the changes.
     */
    protected function restartQueueWorkers(): void
    {
        Cache::forever('illuminate:queue:restart', Date::now()->getTimestamp());
    }

    public function delete(string $name): void
    {
        foreach (Site::all() as $site) {
            $site->execute(function () use ($name): void {
                if ($this->isActive($name)) {
                    $this->deactivate($name);
                }
            });
        }

        $this->unlink($name);
        File::deleteDirectory($this->path($name));
        $this->forgetInstalled();
    }

    /**
     * Link the package's `public` directory into the app's, serving its assets as `{plugins|themes}/{name}/...`.
     */
    public function link(string $name): void
    {
        $target = $this->path($name).'/public';
        $link = $this->publicPath($name);

        if (! File::isDirectory($target) || file_exists($link) || is_link($link)) {
            return;
        }

        File::ensureDirectoryExists(dirname($link));
        File::link($target, $link);
    }

    public function unlink(string $name): void
    {
        if (is_link($link = $this->publicPath($name))) {
            File::delete($link);
        }
    }

    /**
     * The links of the installed packages' `public` directories, keyed by their location, as `storage:link` expects them.
     *
     * @return array<string, string>
     */
    public function links(): array
    {
        if (! File::isDirectory($this->path())) {
            return [];
        }

        return collect(File::directories($this->path()))
            ->filter(fn (string $path): bool => File::isDirectory($path.'/public'))
            ->mapWithKeys(fn (string $path): array => [$this->publicPath(basename($path)) => $path.'/public'])
            ->all();
    }

    /**
     * The owner key of the package's entries, terms, meta and settings.
     */
    public function owner(string $name): string
    {
        return $this->directory().'/'.$name;
    }

    /**
     * Delete the package's data on every site.
     */
    public function purge(string $name): void
    {
        $owner = $this->owner($name);

        foreach (Site::all() as $site) {
            $site->execute(function () use ($owner): void {
                Entry::withAnyStatus()->ownedBy($owner)->lazyById()->each->forceDelete();
                Term::query()->ownedBy($owner)->lazyById()->each->delete();
                Setting::query()->ownedBy($owner)->delete();
                EntryMeta::query()->ownedBy($owner)->delete();
                TermMeta::query()->ownedBy($owner)->delete();
                UserMeta::query()->ownedBy($owner)->delete();
                DatabaseNotification::query()->ownedBy($owner)->delete();

                app(SettingCache::class)->flush();
            });
        }
    }

    /**
     * @return array{slug: string, name: string, version: string|null, description: string|null}
     */
    public function manifest(string $path): array
    {
        $manifest = json_decode(File::get($path.'/composer.json'), true);
        $slug = Str::afterLast($manifest['name'] ?? '', '/');
        if (! $slug) {
            throw new DomainException("Manifest [$path/composer.json] requires a package name.");
        }

        return [
            'slug' => $slug,
            'name' => $manifest['extra']['index']['name'] ?? Str::headline($slug),
            'version' => $manifest['version'] ?? null,
            'description' => $manifest['description'] ?? null,
        ];
    }

    public function path(?string $name = null): string
    {
        return base_path($this->directory()).($name ? '/'.$name : '');
    }

    public function publicPath(?string $name = null): string
    {
        return public_path($this->directory()).($name ? '/'.$name : '');
    }

    public function storagePath(?string $name = null): string
    {
        return storage_path('app/'.$this->directory()).($name ? '/'.$name : '');
    }

    /**
     * Register the package's PSR-4 namespaces and its scoped dependencies.
     */
    protected function autoload(string $path): void
    {
        if (isset(self::$autoloaded[$path])) {
            return;
        }

        $manifest = json_decode(File::get($path.'/composer.json'), true);
        $loader = new ClassLoader;

        foreach ($manifest['autoload']['psr-4'] ?? [] as $namespace => $directories) {
            $loader->addPsr4($namespace, array_map(fn (string $directory): string => $path.'/'.$directory, (array) $directories));
        }

        $loader->register();

        if (File::isFile($path.'/vendor-prefixed/autoload.php')) {
            require_once $path.'/vendor-prefixed/autoload.php';
        }

        self::$autoloaded[$path] = true;
    }

    /**
     * The active packages, keyed by their owner key, like `plugins/blog`.
     *
     * @return Collection<string, array{slug: string, name: string, version: string|null, description: string|null, status: string}>
     */
    public function activeOwners(): Collection
    {
        return $this->list()
            ->where('status', 'active')
            ->keyBy(fn (array $package): string => $this->owner($package['slug']));
    }
}
