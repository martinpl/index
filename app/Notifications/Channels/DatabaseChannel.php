<?php

namespace App\Notifications\Channels;

use App\Notifications\Notice;
use Illuminate\Notifications\Channels\DatabaseChannel as BaseDatabaseChannel;
use Illuminate\Notifications\Notification;

/**
 * The `database` channel of `Notice`, storing the package that sent it too, like `plugins/blog`, so the notification center
 * shows it and the notification is deleted with the package.
 */
class DatabaseChannel extends BaseDatabaseChannel
{
    /**
     * @param  Notice  $notification
     * @return array<string, mixed>
     */
    protected function buildPayload($notifiable, Notification $notification): array
    {
        return [
            ...parent::buildPayload($notifiable, $notification),
            'owner' => $notification->databaseOwner(),
        ];
    }
}
