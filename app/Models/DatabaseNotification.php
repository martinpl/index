<?php

namespace App\Models;

use App\Facades\Action;
use App\Models\Concerns\BelongsToSite;
use App\Models\Concerns\HasOwner;
use App\Notifications\Notice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Notifications\DatabaseNotification as BaseDatabaseNotification;

/**
 * A notification sent through the `database` channel, stored in the notifications table of the site and shown in the
 * notification center of the admin bar.
 *
 * @property string $owner The package that sent it, like `plugins/blog`, or `core` for the app.
 *
 * @phpstan-import-type NoticeButton from Notice
 */
class DatabaseNotification extends BaseDatabaseNotification
{
    use BelongsToSite, HasOwner, Prunable;

    /**
     * The number of days a notification is kept once read.
     */
    public const KEPT_READ_DAYS = 30;

    /**
     * Notifications change only when read, which `read_at` records.
     */
    public const UPDATED_AT = null;

    /**
     * The buttons that do something, keyed by their position: links, and actions whose hook has callbacks, so not those of
     * an inactive package.
     *
     * @return array<int, NoticeButton>
     */
    public function buttons(): array
    {
        return array_filter(
            $this->data['buttons'] ?? [],
            fn (array $button): bool => isset($button['url']) || (isset($button['action']) && Action::has($button['action'])),
        );
    }

    /**
     * Run the action hook of a button with the notification and the button's arguments, then delete the notification, as
     * acting on it resolves it. Returns false, running nothing, when the button runs no action or is hidden.
     */
    public function runAction(int $index): bool
    {
        $button = $this->buttons()[$index] ?? null;

        if (! isset($button['action'])) {
            return false;
        }

        Action::run($button['action'], $this, $button['arguments']);

        return (bool) $this->delete();
    }

    /**
     * The notifications read long enough ago to delete, as the notification center lists only the latest. Unread ones are
     * kept, so none is deleted before the user sees it.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where('read_at', '<=', now()->subDays(self::KEPT_READ_DAYS));
    }
}
