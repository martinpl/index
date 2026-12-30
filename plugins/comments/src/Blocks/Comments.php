<?php

namespace Comments\Blocks;

use App\Blocks\Block;
use App\Models\Entry;
use Comments\Entries\Comment;
use Comments\Settings\Discussion;
use Livewire\Livewire;

/**
 * Shows the comments of the entry the site shows, and the form commenting on it, where a layout places it, for the entries
 * of the types with the comments feature, through the `comments::entry-comments` Livewire component.
 */
class Comments extends Block
{
    public static string $type = 'comments';

    /**
     * @return array{name?: string, icon?: string, description?: string, entry_types?: list<string>}
     */
    public static function config(): array
    {
        return [
            'icon' => 'lucide-messages-square',
            'description' => 'Where the layout shows the comments of its entries, and the form commenting on them.',
            'entry_types' => ['layout'],
        ];
    }

    /**
     * Render the comments of the entry the site shows, or nothing when it shows none, one without the comments
     * feature, or a closed one without comments.
     */
    public function render(): string
    {
        $entry = Entry::current();

        if (! $entry?->exists || ! $entry->hasFeature('comments')) {
            return '';
        }

        if (! Discussion::isOpen($entry) && Comment::query()->where('parent_id', $entry->getKey())->doesntExist()) {
            return '';
        }

        return Livewire::mount('comments::entry-comments', [
            'entry' => $entry,
            'blockAttributes' => $this->htmlAttributes()->getAttributes(),
        ]);
    }

    public function placeholder(): string
    {
        return __('The comments of the entry shown, for entries that may be commented on.');
    }
}
