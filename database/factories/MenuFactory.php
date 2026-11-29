<?php

namespace Database\Factories;

use App\Entries\Menu;
use App\Enums\EntryStatus;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Menu>
 */
class MenuFactory extends Factory
{
    protected $model = Menu::class;

    /**
     * @return array{type: string, status: string, slug: string, name: string, content: list<array{label: string, url: string, children: list<array<string, mixed>>}>, user_id: null, parent_id: null, order: int, owner: string}
     */
    public function definition(): array
    {
        $name = Str::title(fake()->unique()->word().' '.fake()->word());

        return [
            'type' => Menu::$type,
            'status' => EntryStatus::Internal->value,
            'slug' => Str::slug($name),
            'name' => $name,
            'content' => [['label' => 'Home', 'url' => '/', 'children' => []]],
            'user_id' => null,
            'parent_id' => null,
            'order' => 0,
            'owner' => 'core',
        ];
    }

    public function trashed(): static
    {
        return $this->state(fn (): array => [
            'status' => EntryStatus::Trash->value,
        ]);
    }
}
