<?php

namespace Howdy\Blocks;

use App\Blocks\Block;
use App\Entries\Menu;
use App\Schema\MenuPicker;
use App\Schema\Text;

/**
 * Heads the page with the title of the site, leading to its home page, and links to its main pages.
 */
class Navbar extends Block
{
    public static string $type = 'navbar';

    /**
     * @return array{name?: string, icon?: string, description?: string}
     */
    public static function config(): array
    {
        return ['icon' => 'lucide-panel-top', 'description' => 'The title of the site with links to its main pages.'];
    }

    public static function schema(): array
    {
        return [
            Text::make('title')
                ->label(__('Title'))
                ->description(__('Defaults to the logo or the name of the site.'))
                ->rules('string', 'max:255'),
            MenuPicker::make('menu')->label(__('Menu')),
        ];
    }

    /**
     * The chosen menu, or null when none is chosen or it was trashed or deleted.
     */
    public function menu(): ?Menu
    {
        return Menu::named($this->data['menu'] ?? null);
    }
}
