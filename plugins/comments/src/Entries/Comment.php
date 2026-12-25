<?php

namespace Comments\Entries;

use App\Facades\EntryType;
use App\Models\Entry;
use App\Models\InternalEntry;
use App\Schema\Text;
use Closure;
use Comments\Enums\CommentStatus;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * A comment on an entry, its parent, kept as an entry with the name of its author as its name and its plain text as its
 * content. Guests leave their email as meta, while users are the authors of their comments.
 *
 * Comments are internal, so they are neither served as pages nor content of the site, and are pending until approved,
 * which the site shows, or marked as spam. Their own statuses keep them out of the published entries.
 *
 * @property string|null $content
 */
class Comment extends InternalEntry
{
    public static string $type = 'comment';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [...parent::casts(), 'content' => 'json'];
    }

    /**
     * Listed and moderated on the page of the comments, whose menu item counts the pending ones, without an editor, as visitors
     * post them on the site.
     *
     * @return array{name?: string, slug?: string, icon?: string, can?: string, listing?: string, editor?: string|null, menu_position?: int, menu_badge?: Closure(): int, statuses?: class-string<CommentStatus>}
     */
    public static function config(): array
    {
        return [
            'icon' => 'lucide-message-square',
            'listing' => 'comments::comments',
            'editor' => null,
            'menu_position' => 20,
            'menu_badge' => static::pendingCount(...),
            'statuses' => CommentStatus::class,
        ];
    }

    /**
     * The email guests leave, which the JSON API gives and takes as meta.
     */
    public static function schema(): array
    {
        return [
            Text::make('author_email')
                ->label(__('Email'))
                ->rules('email', 'max:255'),
        ];
    }

    /**
     * The plain text of the comment.
     *
     * @return list<mixed>
     */
    public function contentRules(): array
    {
        return ['required', 'string', 'max:5000'];
    }

    /**
     * The entry commented on, of a type with the comments feature.
     *
     * @return list<mixed>
     */
    public function parentRules(): array
    {
        return ['required', 'integer', Rule::exists(Entry::class, 'id')->whereIn('type', EntryType::withFeature('comments')->keys()->all())];
    }

    /**
     * The number of comments waiting to be approved.
     */
    public static function pendingCount(): int
    {
        return static::query()->withAnyStatus()->where('status', CommentStatus::Pending)->count();
    }

    /**
     * The ability of the users who moderate comments, whose own comments are approved right away.
     */
    public static function moderationAbility(): string
    {
        return EntryType::get(static::$type)['can'];
    }

    /**
     * Comments get a slug of their own, rather than one made of the name of their author, so comments of the same author
     * posted at the same time do not take the same slug.
     */
    public function defaultSlug(): string
    {
        return Str::lower(Str::ulid());
    }

    /**
     * The entry commented on, whatever its status.
     *
     * @return BelongsTo<Entry, $this>
     */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(Entry::class, 'parent_id')->withoutGlobalScope('published');
    }

    public function isPending(): bool
    {
        return $this->status === CommentStatus::Pending;
    }

    public function isApproved(): bool
    {
        return $this->status === CommentStatus::Approved;
    }

    public function isSpam(): bool
    {
        return $this->status === CommentStatus::Spam;
    }

    /**
     * The email of the author: the one left with the comment, by a guest or through the JSON API, or the one of the user.
     */
    public function authorEmail(): ?string
    {
        return $this->getMeta('author_email') ?? $this->user?->email;
    }

    /**
     * The URL of the approved comment, on the page of the entry it comments on, or null when the site does not show it.
     */
    public function url(): ?string
    {
        $entryUrl = $this->isApproved() ? $this->entry?->url() : null;

        return $entryUrl ? "$entryUrl#comment-$this->id" : null;
    }

    public function approve(): bool
    {
        return $this->update(['status' => CommentStatus::Approved]);
    }

    public function unapprove(): bool
    {
        return $this->update(['status' => CommentStatus::Pending]);
    }

    public function markAsSpam(): bool
    {
        return $this->update(['status' => CommentStatus::Spam]);
    }
}
