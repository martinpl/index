<?php

namespace App\Providers;

use App\Assets\Vite;
use App\Blocks\Content;
use App\Blocks\Heading;
use App\Blocks\Image;
use App\Blocks\Paragraph;
use App\Blocks\Section as SectionBlock;
use App\Entries\File;
use App\Entries\Layout;
use App\Entries\Menu;
use App\Entries\Page;
use App\Entries\Section;
use App\Exceptions\SiteNotInstalledException;
use App\Facades\Action as ActionFacade;
use App\Facades\Assets as AssetsFacade;
use App\Facades\BlockType as BlockTypeFacade;
use App\Facades\EntryFeature as EntryFeatureFacade;
use App\Facades\EntryType as EntryTypeFacade;
use App\Facades\ImageSizes as ImageSizesFacade;
use App\Facades\Settings as SettingsFacade;
use App\Facades\TermType as TermTypeFacade;
use App\Foundation\Action;
use App\Foundation\AdminBar;
use App\Foundation\Assets;
use App\Foundation\BlockType;
use App\Foundation\DashboardMenu;
use App\Foundation\EntryFeature;
use App\Foundation\EntryType;
use App\Foundation\Filter;
use App\Foundation\ImageSizes;
use App\Foundation\Layouts;
use App\Foundation\Menus;
use App\Foundation\Meta;
use App\Foundation\PageTemplates;
use App\Foundation\Plugin;
use App\Foundation\Role;
use App\Foundation\Settings;
use App\Foundation\SiteHealth;
use App\Foundation\TermType;
use App\Foundation\Theme;
use App\Health\CoreChecks;
use App\Hooks\AdminMenus;
use App\Hooks\Document;
use App\Models\ApiToken;
use App\Models\Entry;
use App\Models\Site;
use App\Models\Term;
use App\Models\User;
use App\Schema\FilePicker;
use App\Schema\Textarea;
use App\Settings\General;
use App\Support\Scheduler;
use App\Support\SettingCache;
use App\Terms\FileFolder;
use Carbon\CarbonImmutable;
use Cn\TailwindMerge;
use Illuminate\Console\Application as Artisan;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Console\Events\ScheduledBackgroundTaskFinished;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\ComponentAttributeBag;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Input\InputOption;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(EntryType::class);
        $this->app->singleton(EntryFeature::class);
        $this->app->singleton(TermType::class);
        $this->app->singleton(BlockType::class);
        $this->app->singleton(Plugin::class);
        $this->app->singleton(Theme::class);
        $this->app->singleton(Role::class);
        $this->app->singleton(Action::class);
        $this->app->singleton(Filter::class);
        $this->app->singleton(AdminBar::class);
        $this->app->singleton(DashboardMenu::class);
        $this->app->singleton(Settings::class);
        $this->app->singleton(Meta::class);
        $this->app->singleton(Assets::class);
        $this->app->singleton(Layouts::class);
        $this->app->singleton(Menus::class);
        $this->app->singleton(ImageSizes::class);
        $this->app->singleton(PageTemplates::class);
        $this->app->singleton(SiteHealth::class);
        $this->app->scoped(SettingCache::class);

        if ($this->app->runningInConsole()) {
            $this->skipPackages();
        }

        $this->app->make(Plugin::class)->bootstrap();
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        CarbonImmutable::macro('inTimezone', fn (): CarbonImmutable => $this->timezone(setting('timezone', config('app.timezone'))));
        CarbonImmutable::macro('toDateFormat', fn (): string => $this->inTimezone()->translatedFormat(General::dateFormat()));
        CarbonImmutable::macro('toTimeFormat', fn (): string => $this->inTimezone()->translatedFormat(General::timeFormat()));
        CarbonImmutable::macro('toDateTimeFormat', fn (): string => $this->inTimezone()->translatedFormat(General::dateFormat().' '.General::timeFormat()));

        $this->registerAttributeBagMacros();

        $this->configureDefaults();

        Relation::enforceMorphMap([
            'entry' => Entry::class,
            'term' => Term::class,
            'user' => User::class,
        ]);

        EntryTypeFacade::register(File::class, [], 'core');
        EntryTypeFacade::register(Page::class, [], 'core');
        EntryTypeFacade::register(Section::class, [], 'core');
        EntryTypeFacade::register(Layout::class, [], 'core');
        EntryTypeFacade::register(Menu::class, [], 'core');

        TermTypeFacade::register(FileFolder::class, [], 'core');

        $this->registerEntryFeatures();

        foreach ([Paragraph::class, Heading::class, Image::class, SectionBlock::class, Content::class] as $block) {
            BlockTypeFacade::register($block, [], 'core');
        }

        AssetsFacade::register(Vite::make('canvas', 'resources/css/canvas.css')->site()->editor(), 'core');

        ImageSizesFacade::register('thumbnail', ['width' => 300, 'height' => 300, 'crop' => true], 'core');
        ImageSizesFacade::register('medium', ['width' => 768, 'height' => 768], 'core');
        ImageSizesFacade::register('large', ['width' => 1536, 'height' => 1536], 'core');

        SettingsFacade::register('general', General::config(), 'core');

        CoreChecks::register();

        Blade::directive('action', fn (string $expression): string => "<?php \\App\\Facades\\Action::run($expression); ?>");
        Blade::directive('filter', fn (string $expression): string => "<?php echo \\App\\Facades\\Filter::apply($expression); ?>");
        Blade::directive('image', fn (string $expression): string => "<?php echo \\App\\Entries\\File::imageTag($expression); ?>");

        ActionFacade::subscribe(Document::class);
        ActionFacade::subscribe(AdminMenus::class);

        Gate::before(fn (User $user, string $ability): ?bool => $user->hasAbility($ability) ?: null);

        Sanctum::usePersonalAccessTokenModel(ApiToken::class);

        $this->recordScheduledTasks();

        if ($this->app->runningInConsole()) {
            $this->linkPackages();
            $this->bootConsoleSite();
        } else {
            $this->bootRequestSite();
        }
    }

    /**
     * Add macros to the attribute bags of components:
     *
     * - `twMerge()` merges the default classes of a component with the consumer's `class` attribute, resolving Tailwind
     *   conflicts in favour of the consumer. Mutates the bag and returns it, like the `twMerge()` macro of
     *   gehrisandro/tailwind-merge-laravel it replaces.
     * - `withoutClass()` returns a copy of the bag without the given class.
     */
    protected function registerAttributeBagMacros(): void
    {
        ComponentAttributeBag::macro('twMerge', function (mixed ...$classes): ComponentAttributeBag {
            /** @var ComponentAttributeBag $this */
            $this->offsetSet('class', TailwindMerge::instance()->merge($classes, (string) $this->get('class', '')));

            return $this;
        });

        ComponentAttributeBag::macro('withoutClass', function (string $class): ComponentAttributeBag {
            /** @var ComponentAttributeBag $this */
            $classes = array_diff(explode(' ', (string) $this->get('class', '')), [$class]);

            return new ComponentAttributeBag([...$this->getAttributes(), 'class' => implode(' ', $classes)]);
        });
    }

    /**
     * The features of core, besides the layout, see `Layout::registered()`: a thumbnail and an excerpt, which content entry
     * types have by default, as their models say, chosen and written in the editor and stored as meta, and an RSS feed of
     * the latest entries, which entry types turn on.
     */
    protected function registerEntryFeatures(): void
    {
        EntryFeatureFacade::register('thumbnail', ['schema' => fn (): array => [
            FilePicker::make('thumbnail')
                ->label(__('Thumbnail'))
                ->type('image')
                ->position(0),
        ], 'position' => 30], 'core');

        EntryFeatureFacade::register('excerpt', ['schema' => fn (): array => [
            Textarea::make('excerpt')
                ->label(__('Excerpt'))
                ->description(__('A short summary of the entry, like in lists of entries.'))
                ->rules('string', 'max:1000')
                ->position(0)
                ->popover(),
        ], 'position' => 40], 'core');

        EntryFeatureFacade::register('feed', ['options' => ['limit' => 10]], 'core');
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    /**
     * Let `storage:link` and `storage:unlink` link the `public` directories of installed plugins and themes.
     */
    protected function linkPackages(): void
    {
        config(['filesystems.links' => [
            ...config('filesystems.links', []),
            ...$this->app->make(Plugin::class)->links(),
            ...$this->app->make(Theme::class)->links(),
        ]]);
    }

    /**
     * Don't boot plugins or the theme when "--skip-plugins" or "--skip-themes" is given, from
     * as early as the plugins' `bootstrap()` methods, which run while services are registered.
     */
    protected function skipPackages(): void
    {
        $input = new ArgvInput;
        if ($input->hasParameterOption('--skip-plugins')) {
            $this->app->make(Plugin::class)->skip();
        }
        if ($input->hasParameterOption('--skip-themes')) {
            $this->app->make(Theme::class)->skip();
        }
    }

    /**
     * Record the last run of every task of the site's schedule, and of the scheduler itself.
     */
    protected function recordScheduledTasks(): void
    {
        // Only the scheduler resolves the schedule, as building it for every command would boot every package's tasks.
        Event::listen(function (CommandStarting $event): void {
            if ($event->command === 'schedule:run') {
                app(Scheduler::class)->recordHeartbeat();
            }
        });
        Event::listen(ScheduledTaskStarting::class, [Scheduler::class, 'recordStarting']);
        Event::listen(ScheduledTaskFinished::class, [Scheduler::class, 'recordFinished']);
        Event::listen(ScheduledBackgroundTaskFinished::class, [Scheduler::class, 'recordBackgroundFinished']);
        Event::listen(ScheduledTaskFailed::class, [Scheduler::class, 'recordFailed']);
    }

    /**
     * Make the site given by the "--site" option or the `INDEX_SITE` environment variable, or the main site, current.
     */
    protected function bootConsoleSite(): void
    {
        Artisan::starting(function (Artisan $artisan): void {
            $artisan->getDefinition()->addOptions([
                new InputOption('site', null, InputOption::VALUE_REQUIRED, 'The ID of the site the command should run on'),
                new InputOption('skip-plugins', null, InputOption::VALUE_NONE, 'Do not boot active plugins'),
                new InputOption('skip-themes', null, InputOption::VALUE_NONE, 'Do not boot the active theme'),
            ]);
        });

        $input = new ArgvInput;
        if ($site = $input->getParameterOption('--site') ?: Env::get('INDEX_SITE')) {
            Site::findOrFail($site)->makeCurrent();

            // Processes inherit the environment, so the commands they start without `--site`, like scheduled ones, run on the site too.
            putenv("INDEX_SITE=$site");
            $_ENV['INDEX_SITE'] = $_SERVER['INDEX_SITE'] = $site;
        } elseif (rescue(fn () => Schema::hasTable('sites'), false, false)) {
            Site::find(1)?->makeCurrent();
        }
    }

    /**
     * Mount the site matching the request and make it current, before any middleware runs.
     * Without any site installed, the installer responds instead.
     */
    protected function bootRequestSite(): void
    {
        $site = rescue(fn (): ?Site => Site::findForRequest($this->app['request']), report: false);

        if (! $site) {
            throw_unless(Site::isInstalled(), SiteNotInstalledException::class);

            abort(404);
        }

        $site->mount($this->app['request'])->makeCurrent();
    }
}
