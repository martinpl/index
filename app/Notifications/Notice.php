<?php

namespace App\Notifications;

use App\Facades\Role;
use App\Models\User;
use App\Notifications\Channels\DatabaseChannel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification as Notifications;
use LogicException;

/**
 * A notification shown in the notification center of the admin bar. A plugin or theme starts it from its service provider,
 * so it shows the package's name, is hidden while the package is inactive, and is deleted with it:
 *
 *     BlogServiceProvider::notice(__('Comment awaiting review'))
 *         ->body($comment->excerpt)
 *         ->link(__('View'), $comment->editUrl())
 *         ->action(__('Approve'), 'blog.approve-comment', ['comment' => $comment->id])->primary()
 *         ->sendTo(abilities: 'comments.manage');
 *
 * The app starts its own with `Notice::make()`.
 *
 * @phpstan-type NoticeButton array{label: string, url: string|null, action: string|null, arguments: array<string, mixed>, variant: string}
 *
 * @phpstan-consistent-constructor
 */
class Notice extends Notification
{
    protected ?string $body = null;

    /**
     * The package sending the notification, like `plugins/blog`, or `core` for the app.
     */
    protected string $owner = 'core';

    /**
     * @var list<NoticeButton>
     */
    protected array $buttons = [];

    public function __construct(protected string $title) {}

    public static function make(string $title): static
    {
        return new static($title);
    }

    public function body(?string $body): static
    {
        $this->body = $body;

        return $this;
    }

    /**
     * Add a button opening the URL, marking the notification read.
     */
    public function link(string $label, string $url): static
    {
        return $this->addButton($label, url: $url);
    }

    /**
     * Add a button running the action hook with the notification and the arguments, then deleting the notification, as acting
     * on it resolves it. A package names its hooks after itself, like `blog.approve-comment`. Their callbacks receive
     * `(DatabaseNotification $notification, array $arguments)` and authorize the user themselves. The button is hidden while
     * the hook has no callbacks.
     *
     * @param  array<string, mixed>  $arguments  Values stored with the notification, so scalars and arrays of them.
     */
    public function action(string $label, string $action, array $arguments = []): static
    {
        return $this->addButton($label, action: $action, arguments: $arguments);
    }

    /**
     * Style the last button added as the main one.
     */
    public function primary(): static
    {
        return $this->variant('default');
    }

    /**
     * Style the last button added as one destroying something.
     */
    public function destructive(): static
    {
        return $this->variant('destructive');
    }

    /**
     * Send the notification to the users, those of the roles, and those who may do any of the abilities, granted directly or
     * through a role, each once. Returns the number of users it was sent to.
     *
     * @param  User|iterable<User>  $users
     * @param  string|list<string>  $roles
     * @param  string|list<string>  $abilities
     */
    public function sendTo(User|iterable $users = [], string|array $roles = [], string|array $abilities = []): int
    {
        $recipients = $this->recipients($users, (array) $roles, (array) $abilities);

        Notifications::send($recipients, $this);

        return $recipients->count();
    }

    /**
     * @param  User|iterable<User>  $users
     * @param  list<string>  $roles
     * @param  list<string>  $abilities
     * @return Collection<int, User>
     */
    protected function recipients(User|iterable $users, array $roles, array $abilities): Collection
    {
        $recipients = collect($users instanceof User ? [$users] : $users);
        $meta = ['roles' => [...$roles, ...$this->rolesGranting($abilities)], 'abilities' => $abilities];

        if ($meta['roles'] || $meta['abilities']) {
            $recipients = $recipients->merge(User::query()->where(function (Builder $query) use ($meta): void {
                foreach ($meta as $key => $values) {
                    foreach ($values as $value) {
                        $query->orWhere(fn (Builder $query) => $query->whereMetaContains($key, $value));
                    }
                }
            })->get());
        }

        return $recipients->unique('id')->values();
    }

    /**
     * The roles granting any of the abilities, as users may be granted them through a role.
     *
     * @param  list<string>  $abilities
     * @return array<int, string>
     */
    protected function rolesGranting(array $abilities): array
    {
        return Role::list()
            ->filter(fn (array $role): bool => array_intersect($abilities, $role['abilities']) !== [])
            ->keys()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    protected function addButton(string $label, ?string $url = null, ?string $action = null, array $arguments = []): static
    {
        $this->buttons[] = [
            'label' => $label,
            'url' => $url,
            'action' => $action,
            'arguments' => $arguments,
            'variant' => 'outline',
        ];

        return $this;
    }

    protected function variant(string $variant): static
    {
        if (! $this->buttons) {
            throw new LogicException('Add a button to the notification before styling it.');
        }

        $this->buttons[array_key_last($this->buttons)]['variant'] = $variant;

        return $this;
    }

    /**
     * @return list<class-string>
     */
    public function via(object $notifiable): array
    {
        return [DatabaseChannel::class];
    }

    /**
     * Set the package sending the notification, like `plugins/blog`, as its service provider's `notice()` does.
     */
    public function owner(string $owner): static
    {
        $this->owner = $owner;

        return $this;
    }

    /**
     * The package stored with the notification by its channel.
     */
    public function databaseOwner(): string
    {
        return $this->owner;
    }

    /**
     * @return array{title: string, body: string|null, buttons: list<NoticeButton>}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->title,
            'body' => $this->body,
            'buttons' => $this->buttons,
        ];
    }
}
