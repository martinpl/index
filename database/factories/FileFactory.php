<?php

namespace Database\Factories;

use App\Entries\File;
use App\Enums\EntryStatus;
use App\Terms\FileFolder;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Files made by the factory point at files that do not exist, use the `StoreFile` action for files that exist.
 *
 * @extends Factory<File>
 */
class FileFactory extends Factory
{
    protected $model = File::class;

    /**
     * @return array{type: string, status: string, slug: string, name: string, content: string, user_id: null, parent_id: null, order: int, owner: string}
     */
    public function definition(): array
    {
        $name = fake()->unique()->word().' '.fake()->word();
        $slug = Str::slug($name);

        return [
            'type' => File::$type,
            'status' => EntryStatus::Internal->value,
            'slug' => $slug,
            'name' => $name,
            'content' => 'files/'.now()->format('Y/m')."/$slug.jpg",
            'user_id' => null,
            'parent_id' => null,
            'order' => 0,
            'owner' => 'core',
        ];
    }

    /**
     * Give the file the meta of a JPEG image, matching the path it is defined with.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (File $file): void {
            $file->setMeta('mime_type', 'image/jpeg', 'core');
            $file->setMeta('metadata', ['filesize' => fake()->numberBetween(10_000, 2_000_000), 'width' => 1200, 'height' => 800], 'core');
        });
    }

    /**
     * Make the file a PDF document.
     */
    public function document(): static
    {
        return $this->state(fn (array $attributes): array => [
            'content' => 'files/'.now()->format('Y/m')."/{$attributes['slug']}.pdf",
        ])->afterCreating(function (File $file): void {
            $file->setMeta('mime_type', 'application/pdf', 'core');
            $file->setMeta('metadata', ['filesize' => fake()->numberBetween(10_000, 2_000_000)], 'core');
        });
    }

    /**
     * Put the file in the given folder.
     */
    public function in(FileFolder $folder): static
    {
        return $this->afterCreating(fn (File $file) => $file->moveTo($folder));
    }

    /**
     * Give the file the given meta, replacing the meta of its kind of file.
     *
     * @param  array<string, mixed>  $meta
     */
    public function meta(array $meta): static
    {
        return $this->afterCreating(function (File $file) use ($meta): void {
            foreach ($meta as $key => $value) {
                $file->setMeta($key, $value, 'core');
            }
        });
    }
}
