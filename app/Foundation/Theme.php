<?php

namespace App\Foundation;

use App\Models\Setting;
use DomainException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Livewire\Livewire;

class Theme extends Package
{
    private const activeTheme = 'active_theme';

    public function boot(): void
    {
        if ($this->skipped) {
            return;
        }

        $name = $this->active();
        if (! $name) {
            return;
        }

        $this->guard($name, function () use ($name): void {
            $this->ensureInstalled($name);

            $path = $this->path($name);
            $this->autoload($path);
            $class = $this->themeClass($path);

            // The root of the theme holds its `blocks`, like `blocks.navbar`, its `components`, like `components.menu` of `<x-menu>`,
            // and optionally an `index.blade.php` replacing the default page.
            View::prependLocation($path);
            // Livewire looks its components up on its own, after those of the core, like `<livewire:search />`.
            Livewire::addLocation(viewPath: $path.'/components');

            $this->registerProvider($name, $class);
        });
    }

    public function isActive(string $name): bool
    {
        return $this->active() === $name;
    }

    /**
     * Whether the site runs without an active theme, serving no frontend.
     */
    public function isHeadless(): bool
    {
        return is_null($this->active());
    }

    public function activate(string $name): void
    {
        Setting::set(self::activeTheme, $name, 'core', autoload: true);
        $this->restartQueueWorkers();
    }

    public function deactivate(string $name): void
    {
        if ($this->isActive($name)) {
            Setting::forget(self::activeTheme);
            $this->restartQueueWorkers();
        }
    }

    protected function directory(): string
    {
        return 'themes';
    }

    private function active(): ?string
    {
        return Setting::get(self::activeTheme);
    }

    /**
     * @return class-string<ServiceProvider>
     */
    private function themeClass(string $path): string
    {
        $slug = $this->manifest($path)['slug'];
        $class = Str::studly($slug).'\\'.Str::studly($slug).'ServiceProvider';

        if (! class_exists($class) || ! is_subclass_of($class, ServiceProvider::class)) {
            throw new DomainException("Theme [$path] must define [$class] as a service provider.");
        }

        return $class;
    }

    /**
     * The URL of the theme's `public/screenshot.png`, previewing it in the dashboard, or null when it has none.
     */
    public function screenshot(string $name): ?string
    {
        return File::isFile($this->path($name).'/public/screenshot.png') ? asset($this->directory()."/$name/screenshot.png") : null;
    }
}
