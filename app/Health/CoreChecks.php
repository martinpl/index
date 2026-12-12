<?php

namespace App\Health;

use App\Enums\HealthCategory;
use App\Enums\ScheduledTaskStatus;
use App\Facades\Plugin;
use App\Facades\SiteHealth;
use App\Facades\Theme;
use App\Models\FailedJob;
use App\Models\Job;
use App\Models\Site;
use App\Models\User;
use App\Support\Scheduler;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

/**
 * The checks and the information Site Health starts with, about the server, the app's configuration, and the scheduler and
 * queue workers running in the background.
 */
class CoreChecks
{
    /**
     * The oldest PHP version still actively supported, older ones receiving security fixes only.
     */
    public const string RECOMMENDED_PHP_VERSION = '8.6';

    /**
     * How long a job may wait for a worker, or the scheduler may not run, before telling that they stopped, in minutes.
     */
    public const int STALE_AFTER_MINUTES = 10;

    /**
     * Free disk space below which the disk is said to be nearly full, and full, in bytes.
     */
    public const int LOW_DISK_SPACE = 1024 ** 3;

    public const int CRITICAL_DISK_SPACE = 100 * 1024 ** 2;

    public static function register(): void
    {
        $checks = [
            'php_version' => ['PHP version', HealthCategory::Security],
            'php_extensions' => ['PHP extensions', HealthCategory::Reliability],
            'debug_mode' => ['Debug mode', HealthCategory::Security],
            'https' => ['HTTPS', HealthCategory::Security],
            'directories' => ['Writable directories', HealthCategory::Reliability],
            'storage_links' => ['Public storage', HealthCategory::Reliability],
            'scheduler' => ['Scheduler', HealthCategory::Reliability],
            'scheduled_tasks' => ['Scheduled tasks', HealthCategory::Reliability],
            'queue_connection' => ['Queue connection', HealthCategory::Performance],
            'queue_worker' => ['Queue worker', HealthCategory::Reliability],
            'failed_jobs' => ['Failed jobs', HealthCategory::Reliability],
            'disk_space' => ['Disk space', HealthCategory::Reliability],
            'mail' => ['Email delivery', HealthCategory::Reliability],
            // TODO? 'optimization' => ['Configuration caching', HealthCategory::Performance],
        ];

        foreach (array_keys($checks) as $position => $key) {
            [$label, $category] = $checks[$key];

            SiteHealth::register($key, [
                'label' => $label,
                'category' => $category,
                'check' => static::class.'@'.Str::camel($key),
                'position' => $position,
            ], 'core');
        }

        $sections = [
            'site' => 'Site',
            'server' => 'Server',
            'database' => 'Database',
            'drivers' => 'Services',
            'theme' => 'Theme',
            'plugins' => 'Plugins',
            'directories' => 'Directories',
        ];

        foreach (array_keys($sections) as $position => $key) {
            SiteHealth::registerInfo($key, [
                'label' => $sections[$key],
                'values' => static::class.'@'.Str::camel($key).'Info',
                'position' => $position,
            ], 'core');
        }
    }

    public function phpVersion(): Result
    {
        if (version_compare(PHP_VERSION, self::RECOMMENDED_PHP_VERSION, '>=')) {
            return Result::good(__('Your site runs a supported version of PHP (:version)', ['version' => PHP_VERSION]));
        }

        return Result::recommended(__('Your site runs an older version of PHP (:version)', ['version' => PHP_VERSION]))
            ->description(__('Upgrade to PHP :recommended or later, which is faster and supported for longer.', [
                'recommended' => self::RECOMMENDED_PHP_VERSION,
            ]))
            ->link(__('Supported versions'), 'https://www.php.net/supported-versions.php');
    }

    public function phpExtensions(): Result
    {
        $missing = array_values(array_filter($this->requiredExtensions(), fn (string $extension): bool => ! extension_loaded($extension)));

        if (! $missing) {
            return Result::good(__('Every required PHP extension is installed'));
        }

        return Result::critical(trans_choice('A required PHP extension is missing|Required PHP extensions are missing', count($missing)))
            ->description(__('Install :extensions, which parts of the site need to work.', ['extensions' => implode(', ', $missing)]));
    }

    public function debugMode(): Result
    {
        if (! config('app.debug')) {
            return Result::good(__('Debug mode is off'));
        }

        $result = app()->isProduction() ? Result::critical(__('Debug mode is on in production')) : Result::recommended(__('Debug mode is on'));

        return $result->description(__('Errors show visitors the details of the code and configuration of the site, like passwords. Set `APP_DEBUG=false` before going live.'));
    }

    public function https(): Result
    {
        if (str_starts_with(url('/'), 'https://')) {
            return Result::good(__('Your site uses HTTPS'));
        }

        return Result::recommended(__('Your site does not use HTTPS'))
            ->description(__('Without HTTPS, what visitors send, like their password, can be read on the way. Serve the site over HTTPS and set `APP_URL` to its `https://` address.'));
    }

    public function directories(): Result
    {
        $unwritable = collect($this->writableDirectories())->reject(fn (bool $required, string $path): bool => is_writable(base_path($path)));

        if ($unwritable->isEmpty()) {
            return Result::good(__('The site can write to its directories'));
        }

        // Plugins and themes are only installed and deleted from the dashboard there, while the site needs the others to run.
        $result = $unwritable->contains(true)
            ? Result::critical(__('The site cannot write to some of its directories'))
            : Result::recommended(__('The site cannot install plugins and themes'));

        return $result->description(__('Let the user running the site write to :directories.', ['directories' => $unwritable->keys()->implode(', ')]));
    }

    public function storageLinks(): Result
    {
        $missing = collect($this->storageLinkPaths())->keys()->reject(fn (string $link): bool => file_exists($link));

        if ($missing->isEmpty()) {
            return Result::good(__('Uploaded files and the assets of plugins and themes are served'));
        }

        return Result::critical(__('Uploaded files or the assets of plugins and themes are not served'))
            ->description(__('Run `php artisan storage:link` to link :links.', [
                'links' => $missing->map(fn (string $link): string => Str::after($link, base_path().DIRECTORY_SEPARATOR))->implode(', '),
            ]));
    }

    public function scheduler(Scheduler $scheduler): Result
    {
        $heartbeat = $scheduler->lastHeartbeat();

        if ($heartbeat && $heartbeat->isAfter(Date::now()->subMinutes(self::STALE_AFTER_MINUTES))) {
            return Result::good(__('The scheduler runs every minute'));
        }

        $result = $heartbeat
            ? Result::critical(__('The scheduler stopped running'))->description(__('It last ran on :date, so scheduled tasks, like checking the health of the site, no longer run. Check that the crontab entry running `php artisan index:schedule` every minute, or `php artisan index:schedule --work`, still runs.', ['date' => Date::instance($heartbeat)->toDateTimeFormat()]))
            : Result::critical(__('The scheduler does not run'))->description(__('Scheduled tasks, like checking the health of the site, never ran. Add a crontab entry running `php artisan index:schedule` every minute, or keep `php artisan index:schedule --work` running.'));

        return $result->link(__('View scheduled tasks'), route('dashboard.schedule'));
    }

    public function scheduledTasks(Scheduler $scheduler): Result
    {
        $failed = $scheduler->lastRuns()->where('status', ScheduledTaskStatus::Failed)->count();

        if (! $failed) {
            return Result::good(__('No scheduled task failed on its last run'));
        }

        return Result::recommended(trans_choice(':count scheduled task failed on its last run|:count scheduled tasks failed on their last run', $failed))
            ->description(__('Their work may not be done until they run again. See why they failed, then run them again.'))
            ->link(__('View scheduled tasks'), route('dashboard.schedule'));
    }

    public function queueConnection(): Result
    {
        $driver = config('queue.connections.'.config('queue.default').'.driver');

        return match ($driver) {
            'sync' => Result::recommended(__('Jobs run while pages load'))
                ->description(__('Without a queue, the work done in the background, like resizing images, slows down the pages starting it. Set `QUEUE_CONNECTION=database` and keep `php artisan index:queue` running.')),
            'null' => Result::critical(__('Jobs are thrown away'))
                ->description(__('The `null` queue connection never runs jobs, like resizing images. Set `QUEUE_CONNECTION=database` and keep `php artisan index:queue` running.')),
            default => Result::good(__('Jobs run in the background')),
        };
    }

    /**
     * Whether a worker runs the jobs of the database queue, the only one whose jobs the site sees.
     */
    public function queueWorker(): ?Result
    {
        if (config('queue.connections.'.config('queue.default').'.driver') !== 'database') {
            return null;
        }

        $waiting = Job::query()->pending()->where('available_at', '<=', Date::now()->subMinutes(self::STALE_AFTER_MINUTES)->getTimestamp())->count();

        if (! $waiting) {
            return Result::good(__('Queued jobs are running'));
        }

        return Result::critical(trans_choice(':count job is waiting to run|:count jobs are waiting to run', $waiting))
            ->description(__('They have waited for more than :minutes minutes, so the queue worker may not be running. Keep `php artisan index:queue` running.', ['minutes' => self::STALE_AFTER_MINUTES]))
            ->link(__('View jobs'), route('dashboard.jobs'));
    }

    public function failedJobs(): Result
    {
        $failed = FailedJob::query()->where('failed_at', '>=', Date::now()->subWeek())->count();

        if (! $failed) {
            return Result::good(__('No job failed in the last week'));
        }

        return Result::recommended(trans_choice(':count job failed in the last week|:count jobs failed in the last week', $failed))
            ->description(__('Their work was not done. See why they failed, then retry them.'))
            ->link(__('View failed jobs'), route('dashboard.jobs', ['tab' => 'failed']));
    }

    public function diskSpace(): ?Result
    {
        $free = rescue(fn (): float|false => disk_free_space(storage_path()), false, false);

        if ($free === false) {
            return null;
        }

        $result = match (true) {
            $free < self::CRITICAL_DISK_SPACE => Result::critical(__('The disk is full')),
            $free < self::LOW_DISK_SPACE => Result::recommended(__('The disk is nearly full')),
            default => null,
        };

        if (! $result) {
            return Result::good(__('The disk has enough free space'));
        }

        return $result->description(__('Only :size are left, so uploads, logs and the cache may soon fail to be saved. Free up space or get a larger disk.', ['size' => Number::fileSize($free, 1)]));
    }

    /**
     * Whether emails, like password resets, reach users in production, as the `log` and `array` mailers only keep them.
     */
    public function mail(): ?Result
    {
        if (! app()->isProduction()) {
            return null;
        }

        if (! in_array(config('mail.mailers.'.config('mail.default').'.transport'), ['log', 'array'], true)) {
            return Result::good(__('Emails are sent'));
        }

        return Result::recommended(__('Emails are not sent'))
            ->description(__('The `:mailer` mailer keeps emails instead of sending them, so users get no password resets or email verifications. Configure a mailer sending emails, like SMTP.', ['mailer' => config('mail.default')]));
    }

    public function optimization(): ?Result
    {
        if (! app()->isProduction()) {
            return null;
        }

        if (app()->configurationIsCached() && app()->routesAreCached() && app()->eventsAreCached()) {
            return Result::good(__('The configuration, routes and events are cached'));
        }

        return Result::recommended(__('The configuration, routes or events are not cached'))
            ->description(__('Reading them on every request slows the site down. Run `php artisan optimize` whenever the site is deployed.'));
    }

    /**
     * @return array<string, scalar|null>
     */
    public function siteInfo(): array
    {
        $site = Site::current();

        return [
            'URL' => url('/'),
            'Site ID' => $site?->id,
            'Sites' => Site::query()->count(),
            'Name' => setting('site_name'),
            'Language' => app()->getLocale(),
            'Timezone' => setting('timezone', config('app.timezone')),
            'Users' => User::query()->count(),
            'Environment' => app()->environment(),
            'Debug mode' => config('app.debug'),
            'Laravel version' => app()->version(),
        ];
    }

    /**
     * @return array<string, scalar|null>
     */
    public function serverInfo(): array
    {
        $extensions = get_loaded_extensions();
        natcasesort($extensions);

        return [
            'Operating system' => PHP_OS_FAMILY.' '.php_uname('r'),
            'Web server' => request()->server->getString('SERVER_SOFTWARE') ?: null,
            'PHP version' => PHP_VERSION,
            'PHP SAPI' => PHP_SAPI,
            'Memory limit' => ini_get('memory_limit'),
            'Max execution time' => ini_get('max_execution_time'),
            'Upload max filesize' => ini_get('upload_max_filesize'),
            'Post max size' => ini_get('post_max_size'),
            'Max input vars' => ini_get('max_input_vars'),
            'OPcache' => extension_loaded('Zend OPcache') && ini_get('opcache.enable'),
            'Image driver' => $this->imageDriver(),
            'Extensions' => implode(', ', $extensions),
        ];
    }

    /**
     * @return array<string, scalar|null>
     */
    public function databaseInfo(): array
    {
        $connection = DB::connection();
        $size = collect(rescue(fn (): array => Schema::getTables(), [], false))->sum('size')
            ?: ($connection->getDriverName() === 'sqlite' ? $this->sqliteSize($connection->getDatabaseName()) : 0);

        return [
            'Driver' => $connection->getDriverName(),
            'Version' => rescue(fn (): string => $connection->getServerVersion(), null, false),
            'Database' => $connection->getDatabaseName(),
            'Table prefix' => $connection->getTablePrefix().Site::current()?->tablePrefix(),
            'Size' => $size ? Number::fileSize($size, 1) : null,
        ];
    }

    /**
     * @return array<string, scalar|null>
     */
    public function driversInfo(): array
    {
        return [
            'Cache' => config('cache.default'),
            'Queue' => config('queue.default'),
            'Session' => config('session.driver'),
            'Mail' => config('mail.default'),
            'Filesystem' => config('filesystems.default'),
            'Log' => config('logging.default'),
            'Broadcasting' => config('broadcasting.default'),
        ];
    }

    /**
     * @return array<string, scalar|null>
     */
    public function themeInfo(): array
    {
        $theme = Theme::list()->firstWhere('status', 'active');

        if (! $theme) {
            return ['Active theme' => __('None, the site is headless')];
        }

        return [
            'Active theme' => $theme['name'],
            'Version' => $theme['version'],
            'Slug' => $theme['slug'],
        ];
    }

    /**
     * The installed plugins, with their version and whether they are active on the site.
     *
     * @return array<string, scalar|null>
     */
    public function pluginsInfo(): array
    {
        return Plugin::list()->mapWithKeys(fn (array $plugin): array => [
            $plugin['name'] => implode(', ', array_filter([$plugin['version'], $plugin['status'] === 'active' ? __('Active') : __('Inactive')])),
        ])->all();
    }

    /**
     * Whether the site can write to each of its directories.
     *
     * @return array<string, scalar|null>
     */
    public function directoriesInfo(): array
    {
        return collect($this->writableDirectories())
            ->mapWithKeys(fn (bool $required, string $path): array => [$path => is_writable(base_path($path)) ? __('Writable') : __('Not writable')])
            ->all();
    }

    /**
     * The size of a SQLite database, whose tables tell their size only when SQLite is built with `dbstat`.
     */
    protected function sqliteSize(string $database): int
    {
        $path = str_starts_with($database, DIRECTORY_SEPARATOR) ? $database : base_path($database);

        return File::isFile($path) ? File::size($path) : 0;
    }

    /**
     * The extensions required by the installed Composer packages, along with the one of the image driver resizing images and
     * `intl`, which formats numbers like file sizes.
     *
     * @return list<string>
     */
    protected function requiredExtensions(): array
    {
        $lock = json_decode(rescue(fn (): string => File::get(base_path('composer.lock')), '{}', false), true);
        $packages = is_array($lock) ? [...$lock['packages'] ?? [], ['require' => $lock['platform'] ?? []]] : [];
        $extensions = ['intl'];

        foreach ($packages as $package) {
            foreach (array_keys($package['require'] ?? []) as $requirement) {
                if (is_string($requirement) && str_starts_with($requirement, 'ext-')) {
                    $extensions[] = substr($requirement, 4);
                }
            }
        }

        if (in_array($driver = $this->imageDriver(), ['gd', 'imagick'], true)) {
            $extensions[] = $driver;
        }

        $extensions = array_unique($extensions);
        sort($extensions);

        return $extensions;
    }

    /**
     * The driver resizing images, `gd` unless configured otherwise.
     */
    protected function imageDriver(): string
    {
        return Config::string('images.default', 'gd');
    }

    /**
     * The directories the site writes to, relative to its base path, with whether the site needs them to run.
     *
     * @return array<string, bool>
     */
    protected function writableDirectories(): array
    {
        return [
            'storage/app' => true,
            'storage/framework' => true,
            'storage/logs' => true,
            'bootstrap/cache' => true,
            'plugins' => false,
            'themes' => false,
        ];
    }

    /**
     * The links `storage:link` creates, keyed by their location, along with the ones serving the assets of plugins and themes.
     *
     * @return array<string, string>
     */
    protected function storageLinkPaths(): array
    {
        return [
            ...config('filesystems.links', []),
            ...Plugin::links(),
            ...Theme::links(),
        ];
    }
}
