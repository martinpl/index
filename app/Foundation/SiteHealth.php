<?php

namespace App\Foundation;

use App\Enums\HealthCategory;
use App\Enums\HealthStatus;
use App\Facades\Filter;
use App\Health\Result;
use App\Models\Site;
use App\Notifications\Notice;
use Closure;
use DomainException;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * The checks of the site's health, each telling whether something keeps the site from working well, like a scheduler that
 * stopped, and the sections of information about the site and the server it runs on, which users share when asking for help.
 *
 * @phpstan-type Check array{key: string, label: string, category: HealthCategory, check: Closure|string, async: bool, position: int, owner: string}
 * @phpstan-type Section array{key: string, label: string, values: Closure|string, position: int, owner: string}
 * @phpstan-type CheckResult array{key: string, label: string, category: HealthCategory, owner: string, status: HealthStatus, title: string, description: string|null, links: list<array{label: string, url: string}>}
 */
class SiteHealth
{
    /**
     * @var array<string, Check>
     */
    protected array $checks = [];

    /**
     * @var array<string, Section>
     */
    protected array $sections = [];

    public function __construct(protected Container $container) {}

    /**
     * Register a check, a closure or a `Class@method` resolved from the container, returning an `App\Health\Result`, or null when it
     * does not apply to the site, like a check of the queue worker while jobs run as they are pushed. Its dependencies are
     * injected from the container. Checks run on every visit to Site Health, so they must be quick. A check waiting on
     * something, like a request to another server, is `async`: Site Health shows the other results first and runs it once the
     * page has loaded. It still runs within a request, so it keeps its timeouts short, like `Http::timeout(5)`.
     *
     * @param  array{label?: string, category?: HealthCategory, check: Closure|string, async?: bool, position?: int}  $config  The `label` names the check, like `PHP version`, and its `category` tells what it is about, reliability by default.
     * @param  string  $owner  Same format as the data owner column, e.g. `core` or `plugins/blog`.
     */
    public function register(string $key, array $config, string $owner): void
    {
        if ($existing = $this->get($key)) {
            throw new DomainException("Site health check [$key] is already registered by [{$existing['owner']}].");
        }

        $this->checks[$key] = [
            'key' => $key,
            'label' => $config['label'] ?? Str::headline($key),
            'category' => $config['category'] ?? HealthCategory::Reliability,
            'check' => $config['check'],
            'async' => $config['async'] ?? false,
            'position' => $config['position'] ?? 10,
            'owner' => $owner,
        ];
    }

    /**
     * Register a section of information about the site, its `values`, a closure or a `Class@method` resolved from the container,
     * returning values keyed by their label, like `['Version' => '2.1.0', 'Licensed' => true]`, injected with their dependencies.
     *
     * @param  array{label?: string, values: Closure|string, position?: int}  $config
     * @param  string  $owner  Same format as the data owner column, e.g. `core` or `plugins/blog`.
     */
    public function registerInfo(string $key, array $config, string $owner): void
    {
        if ($existing = $this->sections[$key] ?? null) {
            throw new DomainException("Site health info [$key] is already registered by [{$existing['owner']}].");
        }

        $this->sections[$key] = [
            'key' => $key,
            'label' => $config['label'] ?? Str::headline($key),
            'values' => $config['values'],
            'position' => $config['position'] ?? 10,
            'owner' => $owner,
        ];
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->checks);
    }

    /**
     * @return Check|null
     */
    public function get(string $key): ?array
    {
        return $this->checks[$key] ?? null;
    }

    /**
     * Whether a check is async, so showing the results means waiting for it.
     */
    public function hasAsyncChecks(): bool
    {
        return collect($this->checks)->contains('async', true);
    }

    /**
     * @return Collection<string, Check>
     */
    public function list(): Collection
    {
        return collect($this->checks)->sortBy('position');
    }

    /**
     * Run the checks, listing the critical issues first, then the recommended improvements, then the checks that passed. A
     * check that fails to run is reported, and listed as a recommended improvement telling why. Leaving out the async checks
     * shows the other results without waiting for them.
     *
     * @return Collection<string, CheckResult>
     */
    public function run(bool $withAsync = true): Collection
    {
        return $this->list()
            ->when(! $withAsync, fn (Collection $checks): Collection => $checks->reject(fn (array $check): bool => $check['async']))
            ->map($this->runCheck(...))
            ->filter()
            ->sortBy(fn (array $result): int => $result['status']->priority());
    }

    /**
     * Run the checks and send a notice to the users who may manage the site's health for each critical issue found since the
     * last time, so an issue is told once, and again once it comes back after having been fixed. Returns the number of
     * issues told.
     */
    public function notifyNewIssues(): int
    {
        $critical = $this->run()->where('status', HealthStatus::Critical);
        $known = Cache::get('site-health:critical', []);

        Cache::forever('site-health:critical', $critical->keys()->all());

        $issues = $critical->except(is_array($known) ? $known : []);

        foreach ($issues as $issue) {
            Notice::make($issue['title'])
                ->owner($issue['owner'])
                ->body($issue['description'])
                ->link(__('Review'), $this->url())->primary()
                ->sendTo(abilities: 'health.manage');
        }

        return $issues->count();
    }

    /**
     * The sections of information about the site, whose values plugins may change through the `site-health.info` filter, like
     * leaving out one telling too much.
     *
     * @return Collection<string, array{key: string, label: string, owner: string, values: array<string, scalar|null>}>
     */
    public function info(): Collection
    {
        $sections = collect($this->sections)->sortBy('position')->map(fn (array $section): array => [
            'key' => $section['key'],
            'label' => $section['label'],
            'owner' => $section['owner'],
            'values' => $this->sectionValues($section),
        ]);

        $filtered = Filter::apply('site-health.info', $sections->all());

        // A filter returning something else than the sections leaves them as they were.
        return is_array($filtered) ? collect($filtered) : $sections;
    }

    /**
     * The information about the site as plain text, one section after another, to paste when asking for help.
     */
    public function report(): string
    {
        return $this->info()->map(function (array $section): string {
            $values = collect($section['values'])->map(fn (mixed $value, string $label): string => __($label).': '.$this->formatValue($value));

            return '### '.__($section['label'])."\n\n".$values->implode("\n");
        })->implode("\n\n");
    }

    /**
     * An information value as it reads, like `Yes` for true.
     */
    public function formatValue(mixed $value): string
    {
        return match (true) {
            $value === true => __('Yes'),
            $value === false => __('No'),
            $value === null || $value === '' => '—',
            default => (string) $value,
        };
    }

    /**
     * @param  Check  $check
     * @return CheckResult|null
     */
    protected function runCheck(array $check): ?array
    {
        try {
            $result = $this->container->call($check['check']);
        } catch (Throwable $exception) {
            report($exception);

            $result = Result::recommended(__('The :check check could not run', ['check' => __($check['label'])]))
                ->description(class_basename($exception).': '.$exception->getMessage());
        }

        if (! $result instanceof Result) {
            return null;
        }

        return [
            'key' => $check['key'],
            'label' => $check['label'],
            'category' => $check['category'],
            'owner' => $check['owner'],
            ...$result->toArray(),
        ];
    }

    /**
     * @param  Section  $section
     * @return array<string, scalar|null>
     */
    protected function sectionValues(array $section): array
    {
        try {
            return (array) $this->container->call($section['values']);
        } catch (Throwable $exception) {
            report($exception);

            return [__('Error') => class_basename($exception).': '.$exception->getMessage()];
        }
    }

    /**
     * The URL of Site Health on the current site, also from the console, where routes lead to the main site.
     */
    protected function url(): string
    {
        return Site::current()?->url('dashboard/health') ?? route('dashboard.health');
    }
}
