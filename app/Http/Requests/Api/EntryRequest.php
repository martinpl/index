<?php

namespace App\Http\Requests\Api;

use App\Facades\BlockType;
use App\Facades\EntryType;
use App\Facades\Filter;
use App\Facades\Meta;
use App\Facades\TermType;
use App\Models\Entry;
use App\Models\Term;
use App\Schema\Field;
use App\Schema\Group;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Adds or updates an entry through the JSON API, validated like the entry editor validates it: its status by the statuses
 * of its type, its blocks by the fields of their types, or its content, when it is not made of blocks, and its parent by the
 * rules of its model, see `Entry::contentRules()`, its terms of the term types of its entry type, and its `meta` by the meta
 * schemas of its type, see `Meta::register()`, through the same `entry.rules` and `entry.{type}.rules` filters, by which
 * plugins also take fields of their own, see `SaveEntry`. An update only changes what it gives.
 */
class EntryRequest extends FormRequest
{
    private ?Entry $entry = null;

    public function authorize(): bool
    {
        abort_unless(EntryType::get($this->route('type'))['api'] ?? false, 404);

        return $this->user()->can(EntryType::get($this->route('type'))['can']);
    }

    /**
     * The entry being updated, or null when one is being added.
     */
    public function entry(): ?Entry
    {
        if (is_null($this->route('entry'))) {
            return null;
        }

        return $this->entry ??= Entry::withAnyStatus()->whereType($this->route('type'))->whereKey($this->route('entry'))->firstOrFail();
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $entry = $this->entry();
        $blocks = $this->blocks();
        $model = new ($this->entryModel());
        $statuses = EntryType::statuses($this->route('type'))->keys()->all();

        $rules = [
            'name' => [$entry ? 'sometimes' : 'required', 'string', 'max:255'],
            'slug' => ['sometimes', 'nullable', 'alpha_dash', 'lowercase', 'max:255', Rule::unique(Entry::class, 'slug')->where('type', $this->route('type'))->ignore($entry)],
            'status' => $statuses ? ['sometimes', Rule::in($statuses)] : ['missing'],
            ...($model->hasBlocks() ? $this->blockRules($blocks) : ['blocks' => ['missing'], ...$this->modelRules('content', $model->contentRules())]),
            ...$this->modelRules('parent_id', $model->parentRules()),
            ...$this->termRules(),
            ...$this->metaRules(),
        ];

        return Filter::apply(['entry.rules', "entry.{$this->route('type')}.rules"], $rules, $entry, $blocks);
    }

    /**
     * The rules the model of the entry type gives the field, checked by an update only when it changes the field, or none when
     * the model leaves the field out.
     *
     * @param  list<mixed>  $rules
     * @return array<string, list<mixed>>
     */
    protected function modelRules(string $field, array $rules): array
    {
        return $rules ? [$field => $this->entry() ? ['sometimes', ...$rules] : $rules] : [];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => __('title'),
            ...collect($this->blocks())
                ->filter(fn (array $block): bool => is_string($block['type']) && BlockType::has($block['type']))
                ->flatMap(fn (array $block, int $index): array => [
                    ...BlockType::form($block['type'])->getValidationAttributes("blocks.$index.data"),
                    ...BlockType::attributesForm()->getValidationAttributes("blocks.$index.attributes"),
                ])
                ->all(),
            ...$this->termTypes()
                ->mapWithKeys(fn (array $termType): array => ["terms.{$termType['key']}.*" => mb_strtolower(__($termType['name']))])
                ->all(),
            ...$this->metaGroup()->getValidationAttributes('meta'),
        ];
    }

    /**
     * The class of the entries of the type, which new entries are made as.
     *
     * @return class-string<Entry>
     */
    public function entryModel(): string
    {
        return EntryType::get($this->route('type'))['model'];
    }

    /**
     * The given blocks, each an array with a type, even when it is not, so the rules can be built for any input, which they
     * then reject.
     *
     * @return list<array<string, mixed>>
     */
    protected function blocks(): array
    {
        $blocks = $this->input('blocks');

        if (! is_array($blocks) || ! array_is_list($blocks)) {
            return [];
        }

        return array_map(fn (mixed $block): array => is_array($block) ? $block + ['type' => null] : ['type' => null], $blocks);
    }

    /**
     * The rules of the blocks, of the block types the entry type offers, and of their data, by the fields of their type.
     *
     * @param  list<array<string, mixed>>  $blocks
     * @return array<string, list<mixed>>
     */
    protected function blockRules(array $blocks): array
    {
        $blockTypes = BlockType::for($this->route('type'))->keys()->all();

        return [
            'blocks' => ['sometimes', 'list'],
            'blocks.*' => ['array'],
            'blocks.*.id' => ['sometimes', 'string', 'max:255', 'distinct'],
            'blocks.*.type' => ['required', 'string', Rule::in($blockTypes)],
            'blocks.*.data' => ['sometimes', 'array'],
            'blocks.*.attributes' => ['sometimes', 'array'],
            ...collect($blocks)
                ->filter(fn (array $block): bool => in_array($block['type'], $blockTypes, true))
                ->flatMap(fn (array $block, int $index): array => [
                    ...BlockType::form($block['type'])->getRules("blocks.$index.data"),
                    ...BlockType::attributesForm()->getRules("blocks.$index.attributes"),
                ])
                ->all(),
        ];
    }

    /**
     * The term types the entry type belongs to.
     *
     * @return Collection<string, array<string, mixed>>
     */
    protected function termTypes(): Collection
    {
        return TermType::list()->filter(fn (array $termType): bool => in_array($this->route('type'), $termType['entry_types'], true));
    }

    /**
     * The rules of the IDs of the terms, keyed by the term types of the entry type.
     *
     * @return array<string, list<mixed>>
     */
    protected function termRules(): array
    {
        return [
            'terms' => ['sometimes', 'array:'.$this->termTypes()->keys()->implode(',')],
            ...$this->termTypes()->flatMap(fn (array $termType): array => [
                "terms.{$termType['key']}" => ['list'],
                "terms.{$termType['key']}.*" => ['integer', 'distinct', Rule::exists(Term::class, 'id')->where('type', $termType['key'])],
            ])->all(),
        ];
    }

    protected function metaGroup(): Group
    {
        return Meta::group(EntryType::metaLocations($this->route('type')));
    }

    /**
     * The rules of the meta, only given meta the meta schema holds, which an update only changes.
     *
     * @return array<string, list<mixed>>
     */
    protected function metaRules(): array
    {
        $group = $this->metaGroup();
        $names = array_map(fn (Field $field): string => $field->name, $group->getChildFields());

        return [
            ...$group->getRules('meta'),
            'meta' => ['sometimes', 'array:'.implode(',', $names)],
        ];
    }
}
