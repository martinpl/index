<?php

namespace App\Actions;

use App\Blocks\BlockCollection;
use App\Facades\BlockType;
use App\Facades\Metabox;
use App\Models\Entry;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class SaveEntry
{
    /**
     * Store the given values of the entry, only changing what they hold: its attributes, its content from its blocks, its terms
     * of the given term types, keeping its terms of other types, and the values of the given metaboxes, as its meta.
     *
     * @param  array{name?: string, slug?: string|null, status?: string, blocks?: list<array{id?: string, type: string, data?: array<string, mixed>, attributes?: array<string, mixed>}>, terms?: array<string, list<int>>, metaboxes?: array<string, array<string, mixed>>}  $values
     */
    public function __invoke(Entry $entry, array $values): Entry
    {
        return DB::transaction(function () use ($entry, $values): Entry {
            $entry->fill(Arr::only($values, ['name', 'slug', 'status']));

            if (array_key_exists('blocks', $values)) {
                $entry->content = new BlockCollection(array_map(BlockType::make(...), $values['blocks']));
            }

            $entry->save();

            if (isset($values['terms'])) {
                $entry->terms()->sync(
                    $entry->terms()->whereNotIn('type', array_keys($values['terms']))->pluck('id')->merge(Arr::flatten($values['terms']))
                );
            }

            foreach ($values['metaboxes'] ?? [] as $key => $metaboxValues) {
                Metabox::save($key, $entry, $metaboxValues);
            }

            return $entry;
        });
    }
}
