<?php

use App\Models\Site;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;
use Symfony\Component\Console\Output\BufferedOutput;

use function Pest\Laravel\artisan;
use function Pest\Laravel\travelTo;

function isSchedulerOf(PendingProcess $process, int $site): bool
{
    return in_array("--site=$site", (array) $process->command, true);
}

/**
 * Run the command working until it is signalled for the given number of seconds, as Laravel doesn't trap signals while
 * testing, returning its output.
 *
 * @param  Closure(int): void  $everySecond
 */
function runScheduleFor(int $seconds, ?Closure $everySecond = null): string
{
    Sleep::fake(syncWithCarbon: true);
    $elapsed = 0;
    Sleep::whenFakingSleep(function () use (&$elapsed, $seconds, $everySecond): void {
        $elapsed++;
        $everySecond?->__invoke($elapsed);

        throw_if($elapsed === $seconds, RuntimeException::class, 'Time is up.');
    });

    $output = new BufferedOutput;
    expect(fn () => Artisan::call('index:schedule', ['--work' => true], $output))->toThrow(RuntimeException::class, 'Time is up.');

    return $output->fetch();
}

test('runs the due tasks of every site once', function () {
    Process::fake();
    Site::factory()->create();

    artisan('index:schedule', ['--whisper' => true])->assertSuccessful();

    foreach ([1, 2] as $site) {
        Process::assertRanTimes(fn (PendingProcess $process): bool => $process->command === [PHP_BINARY, 'artisan', 'schedule:run', "--site=$site", '--whisper']
            && $process->timeout === null);
    }
});

test('reports the schedulers that fail, after running the schedule of the other sites', function () {
    Process::fake(fn (PendingProcess $process) => Process::result(exitCode: isSchedulerOf($process, 2) ? 1 : 0));
    Site::factory(2)->create();

    artisan('index:schedule')
        ->expectsOutputToContain('The scheduler of site [2] failed with exit code [1].')
        ->assertFailed();

    Process::assertRanTimes(fn (PendingProcess $process): bool => isSchedulerOf($process, 3), 1);
});

test('shows the output of the schedulers with their site', function () {
    Process::fake(['*' => Process::result(output: "Running [inspire]\nDone\n")]);

    artisan('index:schedule')
        ->expectsOutput('[site 1] Running [inspire]')
        ->expectsOutput('[site 1] Done')
        ->assertSuccessful();
});

test('keeps running the schedule of every site at the start of every minute, with the sites created since', function () {
    Process::fake();
    travelTo(now()->setDate(2026, 11, 7)->setTime(13, 5, 30));

    runScheduleFor(seconds: 91, everySecond: function (int $elapsed): void {
        if ($elapsed === 1) {
            Site::factory()->create();
        }
    });

    Process::assertRanTimes(fn (PendingProcess $process): bool => isSchedulerOf($process, 1), 3);
    Process::assertRanTimes(fn (PendingProcess $process): bool => isSchedulerOf($process, 2), 2);
});
