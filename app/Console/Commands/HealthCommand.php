<?php

namespace App\Console\Commands;

use App\Enums\HealthStatus;
use App\Facades\SiteHealth;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;

#[Signature('index:health
    {--info : Show the information about the site and the server it runs on, instead of running the checks}')]
#[Description('Run the checks of the site\'s health, failing when one finds a critical issue')]
class HealthCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        return $this->option('info') ? $this->showInfo() : $this->runChecks();
    }

    /**
     * List the results of the checks, the most pressing first, with why the issues matter and how to fix them.
     */
    protected function runChecks(): int
    {
        $results = SiteHealth::run();

        $this->newLine();

        foreach ($results as $result) {
            $this->components->twoColumnDetail(OutputFormatter::escape($result['title']), '<fg=gray>'.$result['category']->label().'</> '.match ($result['status']) {
                HealthStatus::Critical => '<fg=red;options=bold>CRITICAL</>',
                HealthStatus::Recommended => '<fg=yellow;options=bold>RECOMMENDED</>',
                HealthStatus::Good => '<fg=green;options=bold>GOOD</>',
            });

            if ($result['status'] !== HealthStatus::Good && $result['description']) {
                $this->line('  <fg=gray>'.OutputFormatter::escape($result['description']).'</>');
            }
        }

        $this->newLine();

        return $results->contains('status', HealthStatus::Critical) ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Show the sections of information, like `about` does.
     */
    protected function showInfo(): int
    {
        $this->newLine();

        foreach (SiteHealth::info() as $section) {
            $this->components->twoColumnDetail('  <fg=green;options=bold>'.OutputFormatter::escape(__($section['label'])).'</>');

            foreach ($section['values'] as $label => $value) {
                $this->components->twoColumnDetail(OutputFormatter::escape(__($label)), OutputFormatter::escape(SiteHealth::formatValue($value)));
            }

            $this->newLine();
        }

        return self::SUCCESS;
    }
}
