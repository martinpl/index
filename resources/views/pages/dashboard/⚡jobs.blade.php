<?php

use App\Listing\Action;
use App\Listing\Column;
use App\Listing\Listing;
use App\Listing\Tab;
use App\Listing\WithListing;
use App\Models\FailedJob;
use App\Models\Job;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component
{
    use WithListing;

    /**
     * The ID of the job whose details are shown.
     */
    #[Locked]
    public ?int $viewing = null;

    /**
     * Whether the job whose details are shown is a failed one.
     */
    #[Locked]
    public bool $viewingFailed = false;

    public function booted(): void
    {
        abort_unless(Gate::allows('jobs.manage'), 403);
    }

    /**
     * @return Builder<Job>
     */
    protected function records(): Builder
    {
        return Job::query();
    }

    /**
     * @return list<Tab>
     */
    protected function tabs(): array
    {
        return [
            Tab::make('pending')->label(__('Pending'))->query(fn (Builder $query) => $query->pending()),
            Tab::make('running')->label(__('Running'))->query(fn (Builder $query) => $query->running()),
            // Failed jobs are kept in their own table, so the tab lists them instead of the queued jobs.
            Tab::make('failed')->label(__('Failed'))->query(fn (): Builder => FailedJob::query()),
        ];
    }

    /**
     * @return list<Column>
     */
    protected function columns(): array
    {
        return [
            Column::make('payload')
                ->label(__('Job'))
                ->searchable()
                ->hideable(false)
                ->render(fn (Job|FailedJob $job): Htmlable|string => $job instanceof FailedJob
                    ? new HtmlString(e($job->displayName()).'<p class="text-muted-foreground mt-0.5 line-clamp-2 max-w-xl text-xs font-normal whitespace-normal">'.e($job->error()).'</p>')
                    : $job->displayName()),
            Column::make('status')->label(__('Status'))->render(fn (Job|FailedJob $job): string => $this->status($job)),
            Column::make('attempts')->label(__('Attempts'))->render(fn (Job|FailedJob $job): ?string => $job instanceof Job ? (string) $job->attempts : null),
            Column::make('queued_at')->label(__('Queued'))->render(fn (Job|FailedJob $job): ?string => $this->formatDate($job->queuedAt())),
            Column::make('id')->label(__('ID'))->sortable()->hidden(),
        ];
    }

    /**
     * @return list<Action>
     */
    protected function actions(): array
    {
        return [
            Action::make('details')
                ->label(__('Details'))
                ->icon('lucide-info')
                ->handle(fn (Collection $jobs) => $this->showDetails($jobs->first())),
            Action::make('retry')
                ->label(__('Retry'))
                ->icon('lucide-rotate-cw')
                ->bulk()
                ->visible(fn (Job|FailedJob $job): bool => $job instanceof FailedJob)
                ->handle(fn (Collection $jobs) => Artisan::call('queue:retry', ['id' => $jobs->pluck('uuid')->all()]))
                ->successMessage(fn (Collection $jobs): string => trans_choice(':count job pushed back onto the queue.|:count jobs pushed back onto the queue.', $jobs->count())),
            Action::make('delete')
                ->label(__('Delete'))
                ->icon('lucide-trash-2')
                ->destructive()
                ->bulk()
                ->confirm(__('Are you sure you want to delete the selected jobs? They will not run.'))
                ->visible(fn (Job|FailedJob $job): bool => $job instanceof FailedJob || ! $job->isRunning())
                ->handle(fn (Collection $jobs) => $jobs->each->delete())
                ->successMessage(fn (Collection $jobs): string => trans_choice(':count job deleted.|:count jobs deleted.', $jobs->count())),
        ];
    }

    protected function configure(Listing $listing): void
    {
        $listing->defaultSort('id', 'desc');
    }

    /**
     * The job whose details are shown, unless it has since run or been deleted.
     */
    #[Computed]
    public function viewedJob(): Job|FailedJob|null
    {
        if (is_null($this->viewing)) {
            return null;
        }

        return $this->viewingFailed ? FailedJob::find($this->viewing) : Job::find($this->viewing);
    }

    protected function showDetails(Job|FailedJob $job): void
    {
        $this->viewing = $job->id;
        $this->viewingFailed = $job instanceof FailedJob;
        unset($this->viewedJob);

        $this->dispatch('open-dialog-job-details');
    }

    /**
     * What the job is doing, like waiting for a worker to run it or having failed.
     */
    protected function status(Job|FailedJob $job): string
    {
        return match (true) {
            $job instanceof FailedJob => __('Failed on :date', ['date' => $this->formatDate($job->failed_at)]),
            $job->isRunning() => __('Running since :date', ['date' => $this->formatDate($job->reserved_at)]),
            $job->isDelayed() => __('Scheduled for :date', ['date' => $this->formatDate($job->available_at)]),
            default => __('Waiting'),
        };
    }

    protected function formatDate(?DateTimeInterface $date): ?string
    {
        return $date ? Date::instance($date)->toDateTimeFormat() : null;
    }

    public function render(): View
    {
        return $this->view()->title(__('Jobs'));
    }
};
?>

<div>
    <x-listing :$listing />

    <x-ui.dialog id="job-details">
        <x-ui.dialog-content class="max-h-[calc(100svh-4rem)] overflow-y-auto sm:max-w-3xl">
            @if ($job = $this->viewedJob)
                <x-ui.dialog-header>
                    <x-ui.dialog-title class="break-all">{{ $job->displayName() }}</x-ui.dialog-title>
                    <x-ui.dialog-description>{{ $this->status($job) }}</x-ui.dialog-description>
                </x-ui.dialog-header>

                <dl class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-2 text-sm">
                    @if ($job instanceof \App\Models\FailedJob)
                        <dt class="text-muted-foreground">{{ __('Connection') }}</dt>
                        <dd>{{ $job->connection }}</dd>
                    @endif
                    @if ($job instanceof \App\Models\Job)
                        <dt class="text-muted-foreground">{{ __('Attempts') }}</dt>
                        <dd>{{ $job->attempts }}</dd>
                    @endif
                    @if ($job->queuedAt())
                        <dt class="text-muted-foreground">{{ __('Queued') }}</dt>
                        <dd>{{ $this->formatDate($job->queuedAt()) }}</dd>
                    @endif
                    @if ($uuid = $job->payload['uuid'] ?? null)
                        <dt class="text-muted-foreground">{{ __('UUID') }}</dt>
                        <dd class="font-mono break-all">{{ $uuid }}</dd>
                    @endif
                </dl>

                @if ($job instanceof \App\Models\FailedJob)
                    <div class="flex min-w-0 flex-col gap-2">
                        <h3 class="text-sm font-medium">{{ __('Exception') }}</h3>
                        <pre class="bg-muted max-h-64 overflow-auto rounded-md p-3 font-mono text-xs break-all whitespace-pre-wrap">{{ $job->exception }}</pre>
                    </div>
                @endif

                <div class="flex min-w-0 flex-col gap-2">
                    <h3 class="text-sm font-medium">{{ __('Payload') }}</h3>
                    <pre class="bg-muted max-h-64 overflow-auto rounded-md p-3 font-mono text-xs">{{ $job->formattedPayload() }}</pre>
                </div>
            @else
                <x-ui.dialog-header>
                    <x-ui.dialog-title>{{ __('Job not found') }}</x-ui.dialog-title>
                    <x-ui.dialog-description>
                        {{ __('The job has run or been deleted since.') }}
                    </x-ui.dialog-description>
                </x-ui.dialog-header>
            @endif
        </x-ui.dialog-content>
    </x-ui.dialog>
</div>
