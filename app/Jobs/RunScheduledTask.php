<?php

namespace App\Jobs;

use App\Support\Scheduler;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;

/**
 * Run a task of the site's schedule now, whether it is due or not, like from the dashboard.
 */
class RunScheduledTask implements ShouldQueue
{
    use Queueable;

    /**
     * @param  string  $task  The key of the task, as the site's schedule keys it.
     */
    public function __construct(public string $task) {}

    public function handle(Scheduler $scheduler): void
    {
        $task = $scheduler->find($this->task) ?? throw new RuntimeException("The scheduled task [{$this->task}] does not exist anymore.");

        $scheduler->run($task);
    }
}
