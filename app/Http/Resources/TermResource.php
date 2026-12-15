<?php

namespace App\Http\Resources;

use App\Facades\Filter;
use App\Models\Term;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A term in the JSON API, whose fields plugins may change through the `api.term` and `api.term.{type}` filters, given the term
 * and the request.
 *
 * @mixin Term
 */
class TermResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return Filter::apply(['api.term', "api.term.{$this->type}"], [
            'id' => $this->id,
            'type' => $this->type,
            'slug' => $this->slug,
            'name' => $this->name,
            'description' => $this->description,
            'parent_id' => $this->parent_id,
        ], $this->resource, $request);
    }
}
