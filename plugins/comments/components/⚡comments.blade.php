<?php

use App\Enums\EntryStatus;
use App\Listing\Action;
use App\Listing\Column;
use App\Listing\Listing;
use App\Listing\Tab;
use App\Listing\WithListing;
use Comments\Entries\Comment;
use Comments\Enums\CommentStatus;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Component;

new class extends Component
{
    use WithListing;

    public function mount(): void
    {
        abort_unless(Gate::allows(Comment::moderationAbility()), 403);
    }

    public function booted(): void
    {
        abort_unless(Gate::allows(Comment::moderationAbility()), 403);
    }

    /**
     * Keep the number of pending comments in the dashboard menu, which is not shown again with the page, up to date.
     */
    public function rendering(): void
    {
        $this->dispatch('menu-badge', key: 'entries.'.Comment::$type, count: Comment::pendingCount());
    }

    /**
     * @return Builder<Comment>
     */
    protected function records(): Builder
    {
        return Comment::withAnyStatus()->with(['user', 'meta', 'entry']);
    }

    /**
     * @return list<Tab>
     */
    protected function tabs(): array
    {
        return [
            Tab::make('all')->label(__('All'))->query(fn (Builder $comments) => $comments->whereIn('status', [CommentStatus::Pending, CommentStatus::Approved])),
            Tab::make('pending')->label(__('Pending'))->query(fn (Builder $comments) => $comments->where('status', CommentStatus::Pending)),
            Tab::make('approved')->label(__('Approved'))->query(fn (Builder $comments) => $comments->where('status', CommentStatus::Approved)),
            Tab::make('spam')->label(__('Spam'))->query(fn (Builder $comments) => $comments->where('status', CommentStatus::Spam)),
            Tab::make('trash')->label(__('Trash'))->query(fn (Builder $comments) => $comments->where('status', EntryStatus::Trash)),
        ];
    }

    /**
     * @return list<Column>
     */
    protected function columns(): array
    {
        return [
            Column::make('name')
                ->label(__('Author'))
                ->searchable()
                ->hideable(false)
                ->description(fn (Comment $comment): ?string => $comment->authorEmail())
                ->states(fn (Comment $comment): array => [
                    'pending' => when($comment->isPending() && $this->tab !== 'pending', __('Pending')),
                ]),
            Column::make('content')
                ->label(__('Comment'))
                ->render(fn (Comment $comment): string => Str::limit($comment->content, 200)),
            Column::make('entry')
                ->label(__('In response to'))
                ->render(fn (Comment $comment): ?string => $comment->entry?->name)
                ->url(fn (Comment $comment): ?string => $comment->entry?->editUrl()),
            Column::make('date')->label(__('Date'))->sortable()->dateTime(),
        ];
    }

    /**
     * @return list<Action>
     */
    protected function actions(): array
    {
        return [
            Action::make('approve')
                ->label(__('Approve'))
                ->icon('lucide-check')
                ->bulk()
                ->visible(fn (Comment $comment): bool => $comment->isPending() || $comment->isSpam())
                ->handle(fn (Collection $comments) => $comments->each->approve())
                ->successMessage(fn (Collection $comments): string => trans_choice(':count comment approved.|:count comments approved.', $comments->count())),
            Action::make('unapprove')
                ->label(__('Unapprove'))
                ->icon('lucide-x')
                ->bulk()
                ->visible(fn (Comment $comment): bool => $comment->isApproved())
                ->handle(fn (Collection $comments) => $comments->each->unapprove())
                ->successMessage(fn (Collection $comments): string => trans_choice(':count comment unapproved.|:count comments unapproved.', $comments->count())),
            Action::make('spam')
                ->label(__('Spam'))
                ->icon('lucide-shield-alert')
                ->bulk()
                ->visible(fn (Comment $comment): bool => $comment->isPending() || $comment->isApproved())
                ->handle(fn (Collection $comments) => $comments->each->markAsSpam())
                ->successMessage(fn (Collection $comments): string => trans_choice(':count comment marked as spam.|:count comments marked as spam.', $comments->count())),
            Action::make('view')
                ->label(__('View'))
                ->icon('lucide-external-link')
                ->visible(fn (Comment $comment): bool => filled($comment->url()))
                ->url(fn (Comment $comment): ?string => $comment->url()),
            Action::make('trash')
                ->label(__('Trash'))
                ->icon('lucide-trash')
                ->destructive()
                ->bulk()
                ->visible(fn (Comment $comment): bool => $comment->trashable())
                ->handle(fn (Collection $comments) => $comments->each->delete())
                ->successMessage(fn (Collection $comments): string => trans_choice(':count comment moved to the trash.|:count comments moved to the trash.', $comments->count())),
            Action::make('restore')
                ->label(__('Restore'))
                ->icon('lucide-undo-2')
                ->bulk()
                ->visible(fn (Comment $comment): bool => $comment->trashed())
                ->handle(fn (Collection $comments) => $comments->each->restore())
                ->successMessage(fn (Collection $comments): string => trans_choice(':count comment restored.|:count comments restored.', $comments->count())),
            Action::make('delete')
                ->label(__('Delete permanently'))
                ->icon('lucide-trash-2')
                ->destructive()
                ->bulk()
                ->confirm(__('Are you sure you want to permanently delete the selected comments?'))
                ->visible(fn (Comment $comment): bool => $comment->trashed() || $comment->isSpam())
                ->handle(fn (Collection $comments) => $comments->each->forceDelete())
                ->successMessage(fn (Collection $comments): string => trans_choice(':count comment permanently deleted.|:count comments permanently deleted.', $comments->count())),
        ];
    }

    protected function configure(Listing $listing): void
    {
        $listing->defaultSort('date', 'desc');
    }

    public function render(): View
    {
        return $this->view()->title(__('Comments'));
    }
};
?>

<x-listing :$listing />
