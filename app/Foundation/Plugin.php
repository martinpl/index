<?php

namespace App\Foundation;

use App\Models\Setting;
use DomainException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

// TODO: Value object for plugin?
class Plugin extends Package
{
    private const activePlugins = 'active_plugins';

    public function boot(): void
    {
        if ($this->skipped) {
            return;
        }

        foreach ($this->active() as $name) {
            $this->guard($name, function () use ($name): void {
                $this->ensureInstalled($name);

                $path = $this->path($name);
                $this->autoload($path);

                $this->registerProvider($name, $this->pluginClass($path));
            });
        }
    }

    /**
     * Call the static `bootstrap()` method of the service provider of every installed plugin declaring `extra.index.bootstrap`
     * in its manifest, active or not, while the app registers its services, before the site and its settings load. Plugins use
     * it for what must start before anything else, like a debugging tool seeing every query, and check whether they are
     * active on the site once the app has booted. Other plugins are not loaded, so their code doesn't run until activated.
     * A plugin failing here is only reported, as there is no site to deactivate it on yet.
     */
    public function bootstrap(): void
    {
        if ($this->skipped || ! File::isDirectory($this->path())) {
            return;
        }

        foreach (File::directories($this->path()) as $path) {
            rescue(function () use ($path): void {
                if (! $this->hasBootstrap($path)) {
                    return;
                }

                $this->autoload($path);
                $class = $this->providerClass($path);

                if (class_exists($class) && method_exists($class, 'bootstrap')) {
                    $class::bootstrap();
                }
            });
        }
    }

    public function isActive(string $name): bool
    {
        return in_array($name, $this->active());
    }

    public function activate(string $name): void
    {
        Setting::set(self::activePlugins, array_unique([...$this->active(), $name]), 'core', autoload: true);
        $this->restartQueueWorkers();
    }

    public function deactivate(string $name): void
    {
        Setting::set(self::activePlugins, array_diff($this->active(), [$name]), 'core', autoload: true);
        $this->restartQueueWorkers();
    }

    protected function directory(): string
    {
        return 'plugins';
    }

    private function active(): array
    {
        return Setting::get(self::activePlugins, [], autoload: true);
    }

    /**
     * @return class-string<ServiceProvider>
     */
    private function pluginClass(string $path): string
    {
        $class = $this->providerClass($path);

        if (! class_exists($class) || ! is_subclass_of($class, ServiceProvider::class)) {
            throw new DomainException("Plugin [$path] must define [$class] as a service provider.");
        }

        return $class;
    }

    private function hasBootstrap(string $path): bool
    {
        if (! File::isFile($path.'/composer.json')) {
            return false;
        }

        return (json_decode(File::get($path.'/composer.json'), true)['extra']['index']['bootstrap'] ?? false) === true;
    }

    private function providerClass(string $path): string
    {
        $slug = Str::studly($this->manifest($path)['slug']);

        return $slug.'\\'.$slug.'ServiceProvider';
    }
}
