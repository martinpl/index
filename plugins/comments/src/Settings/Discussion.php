<?php

namespace Comments\Settings;

use App\Models\Entry;
use App\Schema\Component;
use App\Schema\Radio;
use App\Schema\Toggle;
use Closure;

class Discussion
{
    /**
     * @return array{title: string, page_title: string, can: string, position: int, schema: Closure(): list<Component>}
     */
    public static function config(): array
    {
        return [
            'title' => 'Discussion',
            'page_title' => 'Discussion Settings',
            'can' => 'settings.manage',
            'position' => 20,
            'schema' => static::schema(...),
        ];
    }

    /**
     * @return list<Component>
     */
    public static function schema(): array
    {
        return [
            Toggle::make('comments_moderation')
                ->label(__('Comments must be approved'))
                ->description(__('Comments wait for approval before they are shown, unless posted by users who moderate comments.'))
                ->default(true),
        ];
    }

    /**
     * Whether an entry takes new comments, chosen in its editor, open unless closed.
     *
     * @return list<Component>
     */
    public static function entrySchema(): array
    {
        return [
            Radio::make('comments')
                ->label(__('Comments'))
                ->description(__('Closed entries take no new comments, while still showing the ones they have.'))
                ->options(['open' => __('Open'), 'closed' => __('Closed')])
                ->default('open')
                ->popover(),
        ];
    }

    /**
     * Determine if the entry takes new comments: its type has the comments feature, and it is not closed.
     */
    public static function isOpen(Entry $entry): bool
    {
        return $entry->hasFeature('comments') && $entry->getMeta('comments') !== 'closed';
    }
}
