<?php

use App\Models\Entry;
use App\Models\User;
use Comments\CommentsServiceProvider;
use Comments\Entries\Comment;
use Comments\Enums\CommentStatus;
use Comments\Settings\Discussion;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\ComponentAttributeBag;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The approved comments of a published entry of a type with the comments feature, oldest first, and the form commenting on
 * it, unless it is closed. Guests give their name and email, while users comment as themselves, and bots filling in the `website` field, hidden
 * from people, are turned away. Comments are approved right away when posted by users who may moderate them or when the
 * site does not moderate them, and pending otherwise. Themes restyle it with their own `blocks.comments` view.
 */
new class extends Component
{
    #[Locked]
    public int $entryId;

    /**
     * The HTML attributes of the root element, those of the block placing the comments.
     *
     * @var array<string, mixed>
     */
    #[Locked]
    public array $blockAttributes = [];

    public string $name = '';

    public string $email = '';

    public string $text = '';

    public string $website = '';

    /**
     * Tells the comment posted awaits moderation.
     */
    public ?string $status = null;

    /**
     * @param  array<string, mixed>  $blockAttributes
     */
    public function mount(Entry $entry, array $blockAttributes = []): void
    {
        $this->entryId = $entry->id;
        $this->blockAttributes = $blockAttributes;
    }

    /**
     * The published entry commented on, or null when it is no longer published.
     */
    #[Computed]
    public function entry(): ?Entry
    {
        return Entry::find($this->entryId);
    }

    /**
     * @return Collection<int, Comment>
     */
    #[Computed]
    public function comments(): Collection
    {
        return Comment::query()->where('parent_id', $this->entryId)->oldest('date')->oldest('id')->get();
    }

    /**
     * Post the comment, while entries that can no longer be commented on are not found.
     */
    public function post(): void
    {
        abort_unless($this->entry && Discussion::isOpen($this->entry), 404);

        $user = auth()->user();
        $validated = $this->validate([
            ...$user ? [] : [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255'],
            ],
            'text' => (new Comment)->contentRules(),
            'website' => ['prohibited'],
        ]);

        $comment = Comment::create([
            'name' => $user->name ?? $validated['name'],
            'content' => $validated['text'],
            'parent_id' => $this->entryId,
            'user_id' => $user?->id,
            'status' => $this->isApprovedRightAway($user) ? CommentStatus::Approved : CommentStatus::Pending,
            'owner' => CommentsServiceProvider::owner(),
        ]);

        if (! $user) {
            $comment->setMeta('author_email', $validated['email'], CommentsServiceProvider::owner());
        }

        $this->reset('text');
        $this->status = $comment->isApproved() ? null : __('Your comment is awaiting moderation.');
        unset($this->comments);
    }

    protected function isApprovedRightAway(?User $user): bool
    {
        return ($user && Gate::forUser($user)->allows(Comment::moderationAbility())) || ! setting('comments_moderation', true);
    }
};
?>

@includeFirst(['blocks.comments', 'comments::blocks.comments'], [
    'attributes' => new ComponentAttributeBag($blockAttributes),
    'entry' => $this->entry,
    'comments' => $this->comments,
    'isOpen' => $this->entry && Discussion::isOpen($this->entry),
])
