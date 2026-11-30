<?php

use App\Console\Commands\QueueCommand;
use App\Models\Site;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;
use Symfony\Component\Console\Output\BufferedOutput;

use function Pest\Laravel\artisan;

function isWorkerOf(PendingProcess $process, int $site): bool
{
    return in_array("--site=$site", (array) $process->command, true);
}

/**
 * Run the command, which works until it is signalled, for the given number of seconds, as Laravel doesn't trap signals
 * while testing, returning its output.
 *
 * @param  Closure(int): void  $everySecond
 */
function runQueueFor(int $seconds, ?Closure $everySecond = null): string
{
    Sleep::fake(syncWithCarbon: true);
    $elapsed = 0;
    Sleep::whenFakingSleep(function () use (&$elapsed, $seconds, $everySecond): void {
        $elapsed++;
        $everySecond?->__invoke($elapsed);

        throw_if($elapsed === $seconds, RuntimeException::class, 'Time is up.');
    });

    $output = new BufferedOutput;
    expect(fn () => Artisan::call('index:queue', [], $output))->toThrow(RuntimeException::class, 'Time is up.');

    return $output->fetch();
}

test('runs the queue of every site with the given options until it is empty', function () {
    Process::fake();
    Site::factory()->create();

    artisan('index:queue', ['connection' => 'database', '--stop-when-empty' => true, '--tries' => 3])
        ->expectsOutputToContain('Starting the worker of site [1].')
        ->expectsOutputToContain('Starting the worker of site [2].')
        ->assertSuccessful();

    foreach ([1, 2] as $site) {
        Process::assertRanTimes(fn (PendingProcess $process): bool => $process->command === [
            PHP_BINARY, 'artisan', 'queue:work', 'database', "--site=$site", '--stop-when-empty',
            '--stop-when-empty-for=0', '--backoff=0', '--max-jobs=0', '--max-time=0', '--memory=128', '--sleep=3', '--rest=0', '--timeout=60', '--tries=3',
        ] && $process->timeout === null);
    }
});

test('stops once the workers processed the jobs they were asked to, without restarting them', function (array $options) {
    Process::fake();
    Sleep::fake();
    $seconds = 0;
    Sleep::whenFakingSleep(function () use (&$seconds): void {
        throw_if(++$seconds === 3, RuntimeException::class, 'The workers keep being restarted.');
    });

    artisan('index:queue', $options)->assertSuccessful();

    Process::assertRanTimes(fn (PendingProcess $process): bool => isWorkerOf($process, 1), 1);
})->with([
    'once' => [['--once' => true]],
    'stop when empty for' => [['--stop-when-empty-for' => 5]],
]);

test('reports the workers failing while running the queue until it is empty, without restarting them', function () {
    Process::fake(fn (PendingProcess $process) => Process::result(exitCode: isWorkerOf($process, 2) ? 1 : 0));
    Site::factory()->create();

    artisan('index:queue', ['--stop-when-empty' => true])
        ->expectsOutputToContain('The worker of site [2] failed with exit code [1].')
        ->assertFailed();

    Process::assertRanTimes(fn (PendingProcess $process): bool => isWorkerOf($process, 2), 1);
});

test('shows the output of the workers with their site', function () {
    Process::fake(['*' => Process::result(output: "Processing job\nJob done\n")]);

    artisan('index:queue', ['--stop-when-empty' => true])
        ->expectsOutput('[site 1] Processing job')
        ->expectsOutput('[site 1] Job done')
        ->assertSuccessful();
});

test('restarts the workers that stop', function () {
    Process::fake(['*' => Process::result(exitCode: 0)]);

    $output = runQueueFor(seconds: 3);

    Process::assertRanTimes(fn (PendingProcess $process): bool => isWorkerOf($process, 1), 4);
    expect($output)->toContain('The worker of site [1] stopped with exit code [0], restarting it.');
});

test('starts the workers of created sites and stops those of deleted sites', function () {
    Process::fake(['*' => Process::describe()->runsFor(iterations: 1000)]);
    $deletedSite = Site::factory()->create();

    $output = runQueueFor(QueueCommand::SYNC_INTERVAL + 1, function (int $elapsed) use ($deletedSite): void {
        if ($elapsed === 1) {
            $deletedSite->delete();
            Site::factory()->create();
        }
    });

    expect($output)
        ->toContain('Starting the worker of site [3].')
        ->toContain("Stopping the worker of deleted site [{$deletedSite->id}].");
    Process::assertRanTimes(fn (PendingProcess $process): bool => isWorkerOf($process, $deletedSite->id), 1);
    Process::assertRanTimes(fn (PendingProcess $process): bool => isWorkerOf($process, 3), 1);
});

test('restarts the workers of every site when the queue is restarted', function () {
    Process::fake(['*' => Process::describe()->runsFor(iterations: 1000)]);
    Site::factory()->create();

    $output = runQueueFor(seconds: 2, everySecond: fn () => Cache::forever('illuminate:queue:restart', now()->getTimestamp()));

    expect($output)->toContain('Restarting the workers of every site.');
});
