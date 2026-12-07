<?php

namespace Database\Factories;

use App\Terms\FileFolder;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<FileFolder>
 */
class FileFolderFactory extends Factory
{
    protected $model = FileFolder::class;

    /**
     * @return array{type: string, slug: string, name: string, owner: string}
     */
    public function definition(): array
    {
        $name = fake()->unique()->word();

        return [
            'type' => FileFolder::$type,
            'slug' => Str::slug($name),
            'name' => Str::headline($name),
            'owner' => 'core',
        ];
    }

    /**
     * Put the folder in the given folder.
     */
    public function in(FileFolder $parent): static
    {
        return $this->state(['parent_id' => $parent->getKey()]);
    }
}
