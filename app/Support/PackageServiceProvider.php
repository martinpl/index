<?php

namespace App\Support;

use App\Assets\Asset;
use App\Assets\Css;
use App\Assets\Js;
use App\Assets\Vite;
use App\Blocks\Block;
use App\Enums\EntryStatusContract;
use App\Enums\HealthCategory;
use App\Facades\Action;
use App\Facades\Assets;
use App\Facades\BlockType;
use App\Facades\EntryFeature;
use App\Facades\EntryType;
use App\Facades\Filter;
use App\Facades\ImageSizes;
use App\Facades\Layouts;
use App\Facades\Menus;
use App\Facades\Meta;
use App\Facades\PageTemplates;
use App\Facades\Settings;
use App\Facades\SiteHealth;
use App\Facades\TermType;
use App\Models\Entry;
use App\Models\Term;
use App\Notifications\Notice;
use App\Schema\Component;
use Closure;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\View\View;
use Illuminate\Log\Logger;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Livewire\Livewire;
use Psr\Log\LoggerInterface;
use ReflectionClass;

abstract class PackageServiceProvider extends ServiceProvider
{
    /**
     * The owner key of the package, e.g. `plugins/blog`, derived from the provider's location.
     */
    public static function owner(): string
    {
        $file = (new ReflectionClass(static::class))->getFileName();

        return Str::of($file)->after(base_path().'/')->explode('/')->take(2)->implode('/');
    }

    /**
     * Add the views of the package under its name: those of its blocks in `blocks`, like `comments::blocks.comments`, and its
     * Blade and Livewire components in `components`, like `<x-comments::badge />` and `<livewire:comments::entry-comments />`.
     */
    protected function addViews(): void
    {
        $name = Str::afterLast(static::owner(), '/');
        $path = base_path(static::owner());

        $this->loadViewsFrom($path, $name);
        Livewire::addNamespace($name, viewPath: "$path/components");
    }

    /**
     * @param  list<class-string<Entry>>  $classes
     */
    protected function addEntryTypes(array $classes): void
    {
        foreach ($classes as $class) {
            EntryType::register($class, [], static::owner());
        }
    }

    /**
     * Add a schema defining meta of the models of the location, like SEO fields of every `entry` or of the categories,
     * `term.category`, owned by the package, see `Meta::register()`. Entry types and features of the package bring their own.
     *
     * @param  array{schema: Closure(): list<Component>, location?: string|list<string>, position?: int}  $config
     */
    protected function addMeta(string $key, array $config): void
    {
        Meta::register($key, $config, static::owner());
    }

    /**
     * Add a feature entry types support, like comments, with its default `options`. Entry types turn it on and off with
     * their `features` config, changing its options, or their models turn it on by default.
     *
     * @param  array{name?: string, options?: array<string, mixed>, schema?: Closure(): list<Component>, position?: int}  $config
     */
    protected function addEntryFeature(string $key, array $config = []): void
    {
        EntryFeature::register($key, $config, static::owner());
    }

    /**
     * Turn a feature on for an entry type of another package, with the options it is changed to, like comments for pages.
     *
     * @param  array<string, mixed>  $options
     */
    protected function addEntryTypeFeature(string $type, string $feature, array $options = []): void
    {
        EntryType::addFeature($type, $feature, $options);
    }

    /**
     * Add a status to those of an entry type of another package, like an archived one for pages.
     */
    protected function addEntryTypeStatus(string $type, EntryStatusContract $status): void
    {
        EntryType::addStatus($type, $status);
    }

    /**
     * @param  list<class-string<Term>>  $classes
     */
    protected function addTermTypes(array $classes): void
    {
        foreach ($classes as $class) {
            TermType::register($class, [], static::owner());
        }
    }

    /**
     * @param  list<class-string<Block>>  $classes
     */
    protected function addBlockTypes(array $classes): void
    {
        foreach ($classes as $class) {
            BlockType::register($class, [], static::owner());
        }
    }

    /**
     * Add a layout the site starts with, like a default one with a navbar and a footer or a blank one, keyed by its slug
     * and made of blocks placing the content of its entries in its content block. Users edit it among the layouts of
     * the site, which keeps the one it has when another package adds the same, and the `default` one shows the entries
     * that choose no other.
     *
     * @param  array{name?: string, content?: list<array{type: string, data?: array<string, mixed>, attributes?: array<string, mixed>}>|Closure(): list<array{type: string, data?: array<string, mixed>, attributes?: array<string, mixed>}>}  $config
     */
    protected function addLayout(string $key, array $config): void
    {
        Layouts::register($key, $config, static::owner());
    }

    /**
     * Add a menu the site starts with, like a main one shown by the navbar, keyed by its slug and made of items, each a link
     * with its `label` and `url`, or an `entry` ID with an optional `label` replacing the name of the entry, nesting its
     * `children`. Users edit it among the menus of the site, which keeps the one it has when another package adds the same.
     *
     * @param  array{name?: string, items?: list<array<string, mixed>>|Closure(): list<array<string, mixed>>}  $config
     */
    protected function addMenu(string $key, array $config): void
    {
        Menus::register($key, $config, static::owner());
    }

    /**
     * Add a size images of the file library are resized to, like a `card` one, rendered with `@image($file, 'card')`. Images are scaled
     * down to fit in the size, or cropped to it when `crop` is true, which needs both a `width` and a `height`, and never scaled up.
     * Images are resized to the size when added, and in the background the first time they are shown when added before it.
     *
     * @param  array{name?: string, width?: int|null, height?: int|null, crop?: bool}  $config
     */
    protected function addImageSize(string $key, array $config): void
    {
        ImageSizes::register($key, $config, static::owner());
    }

    /**
     * Add the template of the page shown for a page role, like `not_found` for the page shown when a page is not found,
     * until a published page is assigned to it. Users edit it in the templates tab of the pages in the dashboard, saving it as a page assigned
     * to the role, and get it back by resetting that page.
     *
     * @param  array{name?: string, slug?: string, content?: list<array{type: string, data?: array<string, mixed>, attributes?: array<string, mixed>}>|Closure(): list<array{type: string, data?: array<string, mixed>, attributes?: array<string, mixed>}>}  $config
     */
    protected function addPageTemplate(string $role, array $config): void
    {
        PageTemplates::register($role, $config, static::owner());
    }

    /**
     * Load the asset, on the site unless told otherwise, telling its type by its path relative to the package:
     * a file in `public` is served as it is, as a stylesheet for `.css`, a script for `.js` or a module script for `.mjs`,
     * while any other path, or a list of them, is an entry point built by the package's own Vite.
     *
     * @param  string|list<string>  $path  Like `resources/css/app.css` or `public/js/menu.js`.
     */
    protected function addAsset(string $name, string|array $path): Asset
    {
        $file = is_string($path) && str_starts_with($path, 'public/') ? Str::after($path, 'public/') : null;

        $asset = match (true) {
            is_null($file) => Vite::make($name, $path),
            str_ends_with($file, '.css') => Css::make($name, $file),
            str_ends_with($file, '.js') => Js::make($name, $file),
            str_ends_with($file, '.mjs') => Js::make($name, $file)->module(),
            default => throw new InvalidArgumentException("Cannot tell the type of asset [$path] by its extension."),
        };

        Assets::register($asset, static::owner());

        return $asset;
    }

    /**
     * @param  array<string, array{title?: string, schema: Closure(): list<Component>, can?: string|null, position?: int, autoload?: bool}>  $pages
     */
    protected function addSettings(array $pages): void
    {
        foreach ($pages as $key => $config) {
            Settings::register($key, $config, static::owner());
        }
    }

    /**
     * @param  list<class-string>  $classes  Classes with `#[Action]` / `#[Filter]` methods.
     */
    protected function addHooks(array $classes): void
    {
        foreach ($classes as $class) {
            Action::subscribe($class);
            Filter::subscribe($class);
        }
    }

    /**
     * Add tasks to the schedule of the sites the package is active on, like a command running daily, which `index:schedule`
     * runs every minute. Users see them, and run them now, in the scheduled tasks of the dashboard, telling them apart by
     * their name, so give a name to the closures and to the tasks that may not overlap.
     *
     * @param  Closure(Schedule): void  $callback
     */
    protected function addSchedule(Closure $callback): void
    {
        $this->callAfterResolving(Schedule::class, $callback);
    }

    /**
     * Add a check to Site Health, returning an `App\Health\Result` telling whether something keeps the package from working well, like
     * a missing API key, or null when it does not apply. Name its key after the package, like `blog.feeds`. Its dependencies are
     * injected from the container. Checks run on every visit to Site Health, so they must be quick. One waiting on another server
     * is `async`, run once the page has loaded, with short timeouts, like `Http::timeout(5)`.
     * Users who may manage the site's health are notified of the critical issues found by the daily check. Its `category` tells
     * whether it is about security, performance, or reliability, the default.
     *
     *     $this->addHealthCheck('blog.feeds', [
     *         'label' => 'Blog feeds',
     *         'category' => HealthCategory::Reliability,
     *         'check' => fn (): Result => Feed::failing()->exists()
     *             ? Result::recommended(__('Some feeds cannot be imported'))->link(__('View feeds'), route('blog.feeds'))
     *             : Result::good(__('Every feed is imported')),
     *     ]);
     *
     * @param  array{label?: string, category?: HealthCategory, check: Closure|string, async?: bool, position?: int}  $config
     */
    protected function addHealthCheck(string $key, array $config): void
    {
        SiteHealth::register($key, $config, static::owner());
    }

    /**
     * Add a section of information about the package to Site Health, which users share when asking for help, its `values`
     * returning values keyed by their label, like `['API' => 'connected', 'Feeds' => 12]`. The `site-health.info` filter
     * changes the values of every section, like leaving out one telling too much.
     *
     * @param  array{label?: string, values: Closure|string, position?: int}  $config
     */
    protected function addHealthInfo(string $key, array $config): void
    {
        SiteHealth::registerInfo($key, $config, static::owner());
    }

    /**
     * Start a notification of the package for the notification center of the admin bar, showing the package's name, hidden
     * while the package is inactive and deleted with it, see `Notice`.
     */
    public static function notice(string $title): Notice
    {
        return Notice::make($title)->owner(static::owner());
    }

    /**
     * Log to the app's log as the package, like `BlogServiceProvider::log()->warning('Feed is down', ['url' => $url])`, so the
     * logs in the dashboard tell its entries apart and filter them.
     */
    public static function log(): LoggerInterface
    {
        // A logger of its own, as adding the context to the app's would mark the entries of everyone else too.
        $logger = Log::driver();

        return (new Logger($logger instanceof Logger ? $logger->getLogger() : $logger, app('events')))
            ->withContext([...Log::sharedContext(), 'owner' => static::owner()]);
    }
}
