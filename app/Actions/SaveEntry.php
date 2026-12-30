<?php

namespace App\Actions;

use App\Blocks\BlockCollection;
use App\Facades\Action;
use App\Facades\BlockType;
use App\Models\Entry;
use Carbon\CarbonInterface;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class SaveEntry
{
    /**
     * Store the given values of the entry, only changing what they hold: its attributes, its content from its blocks, or as
     * given when it is not made of blocks, its terms of the given term types, keeping its terms of other types, and its given
     * meta, ignoring meta no meta schema defines, see `Meta::register()`.
     * Plugins store the values of fields of their own on the `entry.saved` and `entry.{type}.saved` actions, given the saved
     * entry and the values.
     *
     * @param  array{name?: string, slug?: string|null, status?: string, date?: CarbonInterface|string|null, user_id?: int|string|null, parent_id?: int|string|null, content?: mixed, meta?: array<string, mixed>, blocks?: list<array{id?: string, type: string, data?: array<string, mixed>, attributes?: array<string, mixed>}>, terms?: array<string, list<int>>}  $values
     */
    public function __invoke(Entry $entry, array $values): Entry
    {
        return DB::transaction(function () use ($entry, $values): Entry {
            $entry->fill(Arr::only($values, ['name', 'slug', 'status', 'user_id', 'parent_id']));

            if (isset($values['date'])) {
                $entry->setCreatedAt($values['date']);
            }

            if (array_key_exists('blocks', $values)) {
                $entry->content = new BlockCollection(array_map(BlockType::make(...), $values['blocks']));
            } elseif (array_key_exists('content', $values) && ! $entry->hasBlocks()) {
                $entry->content = $values['content'];
            }

            $entry->save();

            if (isset($values['terms'])) {
                $entry->terms()->sync(
                    $entry->terms()->whereNotIn('type', array_keys($values['terms']))->pluck('id')->merge(Arr::flatten($values['terms']))
                );
            }

            if (isset($values['meta'])) {
                $entry->saveMeta($values['meta']);
            }

            Action::run(['entry.saved', "entry.{$entry->type}.saved"], $entry, $values);

            return $entry;
        });
    }
}
