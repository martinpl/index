<?php

namespace App\Http\Controllers\Api;

use App\Facades\EntryType;
use App\Facades\TermType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\TermRequest;
use App\Http\Resources\TermResource;
use App\Models\Term;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * The terms of a term type in the JSON API, for users with a token. They may read the terms of the types of entry types served on
 * the site, while those with the ability of the term type may read those of any type.
 */
class TermController extends Controller
{
    /**
     * The terms of the type by name, filtered by the query, paginated.
     */
    public function index(Request $request, string $type): AnonymousResourceCollection
    {
        $this->authorizeReading($type);

        $filters = $request->validate([
            'slug' => ['nullable', 'string'],
            'parent' => ['nullable', 'integer'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $terms = Term::whereType($type)
            ->when($filters['slug'] ?? null, fn (Builder $query, string $slug) => $query->where('slug', $slug))
            ->when($filters['parent'] ?? null, fn (Builder $query, int $parent) => $query->where('parent_id', $parent))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($filters['per_page'] ?? 20)
            ->withQueryString();

        return TermResource::collection($terms);
    }

    public function show(string $type, int $term): TermResource
    {
        $this->authorizeReading($type);

        return new TermResource(Term::whereType($type)->findOrFail($term));
    }

    public function store(TermRequest $request, string $type): TermResource
    {
        $term = Term::create([...$request->validated(), 'type' => $type, 'owner' => 'core']);

        return new TermResource($term);
    }

    public function update(TermRequest $request): TermResource
    {
        $term = $request->term();
        $term->update($request->validated());

        return new TermResource($term);
    }

    public function destroy(string $type, int $term): Response
    {
        abort_unless(TermType::get($type)['api'] ?? false, 404);
        Gate::authorize(TermType::get($type)['can']);

        Term::whereType($type)->findOrFail($term)->delete();

        return response()->noContent();
    }

    /**
     * Allow reading the terms of the type when it belongs to an entry type served on the site, or when the user may manage them,
     * while the terms of unknown types, of those left out of the API, and of other types for anyone else, are not found.
     */
    protected function authorizeReading(string $type): void
    {
        $termType = TermType::get($type) ?? abort(404);

        abort_unless($termType['api'], 404);

        $isServed = EntryType::withoutInternal()->keys()->intersect($termType['entry_types'])->isNotEmpty();

        abort_unless($isServed || Gate::allows($termType['can']), 404);
    }
}
