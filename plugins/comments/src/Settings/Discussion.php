<?php

namespace Comments\Settings;

use App\Schema\Component;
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
}
