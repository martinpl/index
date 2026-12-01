<?php

namespace App\Console\Commands;

use App\Models\Site;
use Carbon\CarbonInterface;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Contracts\Process\InvokedProcess;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;

#[Signature('index:schedule
    {--work : Keep running the schedule of every site every minute, instead of once from a crontab entry}
    {--whisper : Do not output a message when no scheduled tasks of a site are ready to run}')]
#[Description('Run the scheduled tasks of every site that are due, with a scheduler for each site')]
class ScheduleCommand extends Command
{
    /**
     * The schedulers running, with the ID of their site.
     *
     * @var list<array{int, InvokedProcess}>
     */
    protected array $schedulers = [];

    /**
     * Indicates if the command should stop running the schedules, once the running ones finish.
     */
    protected bool $shouldQuit = false;

    /**
     * Indicates if the scheduler of a site failed.
     */
    protected bool $hasFailed = false;

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        if (! $this->option('work')) {
            $this->runSchedules();

            foreach ($this->schedulers as [$site, $scheduler]) {
                $this->reportExitCode($site, $scheduler->wait()->exitCode());
            }

            return $this->hasFailed ? self::FAILURE : self::SUCCESS;
        }

        $this->components->info('Running the scheduled tasks of every site every minute.');

        $this->listenForSignals();

        return $this->work();
    }

    /**
     * Run the schedules at the start of every minute, until the command is signalled and the running schedulers finish.
     */
    protected function work(): int
    {
        $lastRun = null;

        while (! $this->shouldQuit || $this->schedulers) {
            if (! $this->shouldQuit && ! $this->isSameMinute($lastRun)) {
                $lastRun = Date::now();

                $this->runSchedules();
            }

            $this->superviseSchedulers();

            Sleep::for(1)->second();
        }

        return self::SUCCESS;
    }

    /**
     * Start the scheduler of every site, running its tasks that are due, at the same time so a site doesn't wait for another.
     */
    protected function runSchedules(): void
    {
        foreach (Site::query()->orderBy('id')->pluck('id') as $site) {
            $this->schedulers[] = [$site, Process::forever()
                ->path(base_path())
                ->start([PHP_BINARY, 'artisan', 'schedule:run', "--site=$site", ...$this->option('whisper') ? ['--whisper'] : []],
                    function (string $type, string $output) use ($site): void {
                        $this->writeOutput($site, $type, $output);
                    })];
        }
    }

    /**
     * Forget the schedulers that finished, reporting those that failed.
     */
    protected function superviseSchedulers(): void
    {
        $this->schedulers = array_values(array_filter($this->schedulers, function (array $scheduler): bool {
            [$site, $process] = $scheduler;

            if ($process->running()) {
                return true;
            }

            $this->reportExitCode($site, $process->wait()->exitCode());

            return false;
        }));
    }

    protected function reportExitCode(int $site, ?int $exitCode): void
    {
        if ($exitCode !== 0) {
            $this->components->error("The scheduler of site [$site] failed with exit code [$exitCode].");

            $this->hasFailed = true;
        }
    }

    protected function isSameMinute(?CarbonInterface $time): bool
    {
        return $time !== null && Date::now()->startOfMinute()->equalTo($time->startOfMinute());
    }

    /**
     * Write the output of the scheduler of the given site, line by line.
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
     * Stop running the schedules once signalled, when `pcntl` defines the signals, letting the running schedulers finish.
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
}
