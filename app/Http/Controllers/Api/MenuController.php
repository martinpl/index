<?php

namespace App\Http\Controllers\Api;

use App\Entries\Menu;
use App\Facades\EntryType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\MenuRequest;
use App\Http\Resources\EntryResource;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Adds, updates and deletes menus through the JSON API with their nested items, as the menu editor does, while they are read
 * like the entries of other types.
 */
class MenuController extends Controller
{
    /**
     * Add the menu, authored by the user of the token. Given the slug of a menu added by the theme or a plugin, it is saved
     * with edits, which the site shows instead.
     */
    public function store(MenuRequest $request): EntryResource
    {
        $menu = Menu::create([
            ...$request->safe()->only(['name', 'slug']),
            'content' => $request->items() ?? [],
            'user_id' => $request->user()->getKey(),
            'owner' => 'core',
        ]);

        return new EntryResource($menu->load(['meta', 'terms']));
    }

    public function update(MenuRequest $request): EntryResource
    {
        $menu = $request->menu();

        $menu->update([
            ...$request->safe()->only(['name', 'slug']),
            ...$request->has('items') ? ['content' => $request->items()] : [],
        ]);

        return new EntryResource($menu->load(['meta', 'terms']));
    }

    /**
     * Delete the menu permanently, or for an edited menu added by the theme or a plugin, discard its edits, as the menu editor does.
     */
    public function destroy(int $menu): Response
    {
        Gate::authorize(EntryType::get(Menu::$type)['can']);

        Menu::query()->whereKey($menu)->firstOrFail()->forceDelete();

        return response()->noContent();
    }
}
