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
use App\Notifications\Notice;
use App\Support\SettingCache;
use Closure;
use Composer\Autoload\ClassLoader;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\File;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Symfony\Component\ErrorHandler\Error\FatalError;
use Throwable;

abstract class Package
{
    /** @var array<string, true> */
    private static array $autoloaded = [];

    protected bool $skipped = false;

    /**
     * The package booting right now, which a fatal error is blamed on.
     */
    private ?string $booting = null;

    /**
     * The packages that failed to boot in this process, keyed by their slug.
     *
     * @var array<string, true>
     */
    private array $failed = [];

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
     * The installed packages, leaving out directories without a valid manifest, so a broken one doesn't break the others.
     *
     * @return Collection<string, array{slug: string, name: string, version: string|null, description: string|null}>
     */
    protected function installed(): Collection
    {
        if (! File::isDirectory($this->path())) {
            return collect();
        }

        return $this->installed ??= collect(File::directories($this->path()))
            ->map(fn (string $path): ?array => rescue(fn (): array => $this->manifest($path), report: false))
            ->filter()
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
     * Whether the package failed to boot in this process, so it may have been deactivated already.
     */
    public function hasFailed(string $name): bool
    {
        return isset($this->failed[$name]);
    }

    /**
     * Deactivate the package that was booting when a fatal error, which cannot be caught, ended the process, like a class no
     * longer matching the interface it implements, so only one request fails.
     */
    public function handleFatalError(FatalError $error): void
    {
        if ($this->booting !== null) {
            $this->fail($this->booting, $error->getMessage());
        }
    }

    /**
     * Run a step of booting the package, deactivating the package when it fails instead of letting it take the site down.
     */
    protected function guard(string $name, Closure $callback): void
    {
        $this->booting = $name;

        try {
            $callback();
        } catch (Throwable $exception) {
            report($exception);
            $this->fail($name, $exception->getMessage());
        } finally {
            $this->booting = null;
        }
    }

    /**
     * Register the service provider of the package, guarding its `boot()` and `bootConsole()` methods too, as the app calls them
     * later, once the providers registered before it have booted. Once one of them failed, the ones after it are not called.
     *
     * @param  class-string<ServiceProvider>  $class
     */
    protected function registerProvider(string $name, string $class): void
    {
        foreach (['boot', 'bootConsole'] as $method) {
            app()->bindMethod([$class, $method], function (ServiceProvider $provider) use ($name, $method): void {
                if (method_exists($provider, $method) && ! $this->hasFailed($name)) {
                    $this->guard($name, fn () => app()->call($provider->$method(...)));
                }
            });
        }

        app()->register($class);
    }

    /**
     * @throws DomainException
     */
    protected function ensureInstalled(string $name): void
    {
        if (! File::isFile($this->path($name).'/composer.json')) {
            throw new DomainException("Manifest [{$this->owner($name)}/composer.json] is missing.");
        }
    }

    /**
     * Deactivate the package on the current site and tell the users who may manage such packages why. Requests failing at the
     * same time do it once, and a failure to do it is only reported, as the site works without it.
     */
    private function fail(string $name, string $reason): void
    {
        $this->failed[$name] = true;

        rescue(fn () => Cache::lock("deactivate-failed:{$this->directory()}", 10)->get(function () use ($name, $reason): void {
            app(SettingCache::class)->flush();

            if (! $this->isActive($name)) {
                return;
            }

            $this->deactivate($name);

            Notice::make(__(':package was deactivated because it failed to start', [
                'package' => $this->installed()->get($name)['name'] ?? Str::headline($name),
            ]))
                ->body(Str::limit($reason, 300))
                ->sendTo(abilities: "{$this->directory()}.manage");
        }));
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
