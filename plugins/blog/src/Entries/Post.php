<?php

namespace Blog\Entries;

use App\Entries\Page;
use App\Models\Entry;

class Post extends Entry
{
    public static string $type = 'post';

    /**
     * @return array{name?: string, slug?: string, icon?: string}
     */
    public static function config(): array
    {
        return ['icon' => 'lucide-newspaper', 'features' => ['feed', 'comments']];
    }

    public static function registered(array $type): void
    {
        Page::registerRole('posts', 'Posts page');
    }
}
