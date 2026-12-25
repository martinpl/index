<?php

namespace App\Http\Controllers\Api;

use App\Actions\SaveEntry;
use App\Enums\EntryStatus;
use App\Facades\EntryType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\EntryRequest;
use App\Http\Resources\EntryResource;
use App\Models\Entry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * The entries of an entry type in the JSON API, for users with a token. They may read the published entries of the types served
 * on the site, while those with the ability of the type may also read its entries of any status, and those of internal types.
 */
class EntryController extends Controller
{
    /**
     * The entries of the type, latest first, filtered by the query, paginated.
     */
    public function index(Request $request, string $type): AnonymousResourceCollection
    {
        $canManage = $this->authorizeReading($type);

        $filters = $request->validate([
            'status' => [$canManage ? 'nullable' : 'prohibited', Rule::in([...(new ($this->model($type)))->statuses(), EntryStatus::Trash->value])],
            'slug' => ['nullable', 'string'],
            'parent' => ['nullable', 'integer'],
            'term' => ['nullable', 'integer'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
            'content' => $this->contentRules(),
        ]);

        $entries = $this->entries($type, $canManage)
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($canManage && ! isset($filters['status']), fn (Builder $query) => $query->whereNot('status', EntryStatus::Trash))
            ->when($filters['slug'] ?? null, fn (Builder $query, string $slug) => $query->where('slug', $slug))
            ->when($filters['parent'] ?? null, fn (Builder $query, int $parent) => $query->where('parent_id', $parent))
            ->when($filters['term'] ?? null, fn (Builder $query, int $term) => $query->whereHas('terms', fn (Builder $query) => $query->whereKey($term)))
            ->with(['meta', 'terms', 'parent'])
            ->latest('date')
            ->latest('id')
            ->paginate($filters['per_page'] ?? 20)
            ->withQueryString();

        return EntryResource::collection($entries);
    }

    public function show(Request $request, string $type, int $entry): EntryResource
    {
        $canManage = $this->authorizeReading($type);

        $request->validate(['content' => $this->contentRules()]);

        return new EntryResource($this->entries($type, $canManage)->with(['meta', 'terms'])->findOrFail($entry));
    }

    public function store(EntryRequest $request, string $type, SaveEntry $save): EntryResource
    {
        $model = $request->model();

        $entry = $save(new $model(['type' => $type, 'user_id' => $request->user()->getKey(), 'owner' => 'core']), $request->validated());

        return new EntryResource($entry->load(['meta', 'terms']));
    }

    public function update(EntryRequest $request, SaveEntry $save): EntryResource
    {
        return new EntryResource($save($request->entry(), $request->validated())->load(['meta', 'terms']));
    }

    /**
     * Move the entry to the trash, or delete it permanently when it is already trashed or `force` is given, as the `entry:delete`
     * command does, while the entries of some types, like files, are always deleted permanently.
     */
    public function destroy(Request $request, string $type, int $entry): EntryResource|Response
    {
        abort_unless(EntryType::get($type)['api'] ?? false, 404);
        Gate::authorize(EntryType::get($type)['can']);

        $entry = Entry::withAnyStatus()->whereType($type)->findOrFail($entry);

        $request->boolean('force') || $entry->trashed() ? $entry->forceDelete() : $entry->delete();

        return $entry->exists ? new EntryResource($entry->load(['meta', 'terms'])) : response()->noContent();
    }

    /**
     * Determine if the user may manage the entries of the type, while the entries of unknown types, of those left out of the API,
     * and of internal ones for anyone else, are not found.
     */
    protected function authorizeReading(string $type): bool
    {
        $entryType = EntryType::get($type) ?? abort(404);

        abort_unless($entryType['api'], 404);

        $canManage = Gate::allows($entryType['can']);

        abort_unless($canManage || EntryType::withoutInternal()->has($type), 404);

        return $canManage;
    }

    /**
     * The rules of the `content` the request asks for: the HTML of the content, by default, or its `structure`, like its blocks.
     *
     * @return list<mixed>
     */
    protected function contentRules(): array
    {
        return ['nullable', Rule::in(['html', 'structure'])];
    }

    /**
     * The class of the entries of the type.
     *
     * @return class-string<Entry>
     */
    protected function model(string $type): string
    {
        return EntryType::get($type)['model'];
    }

    /**
     * @return Builder<Entry>
     */
    protected function entries(string $type, bool $canManage): Builder
    {
        return Entry::query()->whereType($type)->when($canManage, fn (Builder $query) => $query->withAnyStatus());
    }
}
