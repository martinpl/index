<?php

namespace App\Console\Commands;

use App\Models\Site;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Process\InvokedProcess;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\InteractsWithTime;
use Illuminate\Support\Sleep;

#[Signature('index:queue
    {connection? : The name of the queue connection to work}
    {--once : Only process the next job on the queue of every site}
    {--stop-when-empty : Stop when the queue of every site is empty}
    {--stop-when-empty-for=0 : Stop the worker of a site when it processed no jobs for the given number of seconds}
    {--backoff=0 : The number of seconds to wait before retrying a job that encountered an uncaught exception}
    {--max-jobs=0 : The number of jobs a worker processes before it is restarted}
    {--max-time=0 : The maximum number of seconds a worker runs before it is restarted}
    {--force : Force the workers to run even in maintenance mode}
    {--memory=128 : The memory limit of a worker in megabytes, or as a percentage of the PHP memory limit}
    {--sleep=3 : The number of seconds to sleep when no job is available}
    {--rest=0 : The number of seconds to rest between jobs}
    {--timeout=60 : The number of seconds a child process can run}
    {--tries=1 : The number of times to attempt a job before logging it failed}')]
#[Description('Start processing jobs on the queue of every site, with a queue worker for each site')]
class QueueCommand extends Command
{
    use InteractsWithTime;

    /**
     * How often to look for created and deleted sites, in seconds.
     */
    public const int SYNC_INTERVAL = 10;

    /**
     * The `SIGTERM` signal, asking a worker to stop once it finishes its current job, which is only defined with `pcntl`.
     */
    protected const int SIGTERM = 15;

    /**
     * The queue worker of each site, keyed by site ID.
     *
     * @var array<int, InvokedProcess>
     */
    protected array $workers = [];

    /**
     * The queue workers of deleted sites, finishing their current job.
     *
     * @var list<InvokedProcess>
     */
    protected array $retiring = [];

    /**
     * Indicates if the workers should exit.
     */
    protected bool $shouldQuit = false;

    /**
     * Indicates if a worker failed while the workers stop on their own.
     */
    protected bool $hasFailed = false;

    public function __construct(protected Cache $cache)
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->listenForSignals();

        $this->syncWorkers();

        return $this->runWorkers();
    }

    /**
     * Supervise the workers of every site until the command is signalled, or until they stop on their own.
     */
    protected function runWorkers(): int
    {
        $lastRestart = $this->getTimestampOfLastQueueRestart();
        $lastSync = $this->currentTime();

        while (! $this->shouldQuit && ($this->workers || ! $this->workersStopOnTheirOwn())) {
            // The workers of every site read the restart signal from the cache of their site, so `queue:restart` without
            // `--site` only reaches the workers of the main site, and the command passes it on to the others.
            if ($this->queueShouldRestart($lastRestart)) {
                $lastRestart = $this->getTimestampOfLastQueueRestart();

                $this->restartWorkers();
            }

            $this->superviseWorkers();

            if (! $this->workersStopOnTheirOwn() && $this->currentTime() - $lastSync >= self::SYNC_INTERVAL) {
                $this->syncWorkers();

                $lastSync = $this->currentTime();
            }

            Sleep::for(1)->second();
        }

        $this->stopWorkers();

        return $this->hasFailed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Start a worker for every site without one, and stop the workers of deleted sites.
     */
    protected function syncWorkers(): void
    {
        $sites = Site::query()->orderBy('id')->pluck('id')->all();

        foreach (array_diff($sites, array_keys($this->workers)) as $site) {
            $this->startWorker($site);
        }

        foreach (array_diff(array_keys($this->workers), $sites) as $site) {
            $this->components->info("Stopping the worker of deleted site [$site].");

            $this->retiring[] = $this->workers[$site]->signal(self::SIGTERM);

            unset($this->workers[$site]);
        }
    }

    /**
     * Restart the workers that stopped, like after `queue:restart` or their maximum number of jobs, unless they stop on
     * their own. A worker failing then is reported, not restarted, so a site failing every time doesn't keep it running.
     */
    protected function superviseWorkers(): void
    {
        foreach ($this->workers as $site => $worker) {
            if ($worker->running()) {
                continue;
            }

            $exitCode = $worker->wait()->exitCode();

            unset($this->workers[$site]);

            if (! $this->workersStopOnTheirOwn()) {
                $this->components->warn("The worker of site [$site] stopped with exit code [$exitCode], restarting it.");

                $this->startWorker($site);
            } elseif ($exitCode !== 0) {
                $this->components->error("The worker of site [$site] failed with exit code [$exitCode].");

                $this->hasFailed = true;
            }
        }

        $this->retiring = array_values(array_filter($this->retiring, fn (InvokedProcess $worker): bool => $worker->running()));
    }

    /**
     * Start the worker of the given site, writing its output prefixed with the site.
     */
    protected function startWorker(int $site): void
    {
        $this->components->info("Starting the worker of site [$site].");

        $this->workers[$site] = Process::forever()
            ->path(base_path())
            ->start([PHP_BINARY, 'artisan', 'queue:work', ...array_filter([$this->argument('connection')]), "--site=$site", ...$this->gatherWorkerOptions()],
                function (string $type, string $output) use ($site): void {
                    $this->writeOutput($site, $type, $output);
                });
    }

    /**
     * Ask every worker to stop once it finishes its current job, to be restarted with the latest code.
     */
    protected function restartWorkers(): void
    {
        $this->components->info('Restarting the workers of every site.');

        foreach ($this->workers as $worker) {
            $worker->signal(self::SIGTERM);
        }
    }

    /**
     * Ask every worker to stop once it finishes its current job, then wait for them.
     */
    protected function stopWorkers(): void
    {
        foreach ($this->workers as $worker) {
            if ($worker->running()) {
                $worker->signal(self::SIGTERM);
            }
        }

        foreach ([...$this->workers, ...$this->retiring] as $worker) {
            $worker->wait();
        }
    }

    /**
     * Gather the queue worker options to pass on to the worker of every site.
     *
     * @return list<string>
     */
    protected function gatherWorkerOptions(): array
    {
        return array_values(array_filter([
            $this->option('once') ? '--once' : null,
            $this->option('stop-when-empty') ? '--stop-when-empty' : null,
            '--stop-when-empty-for='.$this->option('stop-when-empty-for'),
            '--backoff='.$this->option('backoff'),
            '--max-jobs='.$this->option('max-jobs'),
            '--max-time='.$this->option('max-time'),
            $this->option('force') ? '--force' : null,
            '--memory='.$this->option('memory'),
            '--sleep='.$this->option('sleep'),
            '--rest='.$this->option('rest'),
            '--timeout='.$this->option('timeout'),
            '--tries='.$this->option('tries'),
        ]));
    }

    /**
     * Determine if the workers stop on their own, once they processed the jobs they were asked to, instead of being restarted.
     */
    protected function workersStopOnTheirOwn(): bool
    {
        return $this->option('once') || $this->option('stop-when-empty') || (int) $this->option('stop-when-empty-for') > 0;
    }

    /**
     * Write the output of the worker of the given site, line by line.
     */
    protected function writeOutput(int $site, string $type, string $output): void
    {
        foreach (preg_split('/\R/', rtrim($output)) ?: [] as $line) {
            if (trim($line) !== '') {
                $this->line("[site $site] $line", $type === 'err' ? 'error' : null);
            }
        }
    }

    /**
     * Enable the signals asking the workers to stop, when `pcntl` defines them.
     */
    protected function listenForSignals(): void
    {
        if (! extension_loaded('pcntl')) {
            return;
        }

        $this->trap([SIGQUIT, SIGTERM, SIGINT], function (): void {
            $this->shouldQuit = true;
        });
    }

    /**
     * Determine if the queue workers should restart.
     */
    protected function queueShouldRestart(mixed $lastRestart): bool
    {
        return $this->getTimestampOfLastQueueRestart() != $lastRestart;
    }

    /**
     * Get the last queue restart timestamp, or null.
     */
    protected function getTimestampOfLastQueueRestart(): mixed
    {
        return $this->cache->get('illuminate:queue:restart');
    }
}
