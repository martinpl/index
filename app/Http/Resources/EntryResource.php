<?php

namespace App\Http\Resources;

use App\Blocks\Block;
use App\Facades\Filter;
use App\Models\Entry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

use function Illuminate\Support\enum_value;

/**
 * An entry in the JSON API, with the HTML of its content, or its blocks as the API takes them when the request asks for them
 * with `content=structure`, or its content as it is stored when it is not made of blocks, like the text of a comment, and its
 * `meta`, the ones its meta schemas define, see `Meta::register()`.
 * Plugins may change its fields through the `api.entry` and `api.entry.{type}` filters, given the entry and the request.
 *
 * @mixin Entry
 */
class EntryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return Filter::apply(['api.entry', "api.entry.{$this->type}"], [
            'id' => $this->id,
            'type' => $this->type,
            'status' => enum_value($this->status),
            'slug' => $this->slug,
            'name' => $this->name,
            'content' => match (true) {
                ! $this->hasBlocks() => $this->content,
                $request->query('content') === 'structure' => $this->content->map(fn (Block $block): array => $block->toArray())->values(),
                default => $this->content->toHtml(),
            },
            'url' => $this->url(),
            'user_id' => $this->user_id,
            'parent_id' => $this->parent_id,
            'order' => $this->order,
            'date' => $this->date,
            'modified' => $this->modified,
            'meta' => $this->metaValues(),
            'terms' => TermResource::collection($this->whenLoaded('terms')),
        ], $this->resource, $request);
    }
}
