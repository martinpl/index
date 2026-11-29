<?php

namespace App\Schema;

use App\Entries\Menu;

/**
 * Chooses one of the menus of the site by its slug, like the menu a navbar shows, linking to editing it for users who may.
 * Get the chosen menu with `Menu::named()`.
 */
class MenuPicker extends Select
{
    public string $view = 'block-editor.menu-picker';

    public static function make(string $name): static
    {
        return parent::make($name)->options(fn (): array => Menu::available()->map(fn (Menu $menu): string => $menu->name)->all());
    }
}
