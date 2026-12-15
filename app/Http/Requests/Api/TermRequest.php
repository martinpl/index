<?php

namespace App\Http\Requests\Api;

use App\Facades\TermType;
use App\Models\Term;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Adds or updates a term through the JSON API, validated like the terms page of the dashboard validates it, its parent being
 * any term of its type other than itself and the terms under it. An update only changes what it gives.
 */
class TermRequest extends FormRequest
{
    private ?Term $term = null;

    public function authorize(): bool
    {
        abort_unless(TermType::get($this->route('type'))['api'] ?? false, 404);

        return $this->user()->can(TermType::get($this->route('type'))['can']);
    }

    /**
     * The term being updated, or null when one is being added.
     */
    public function term(): ?Term
    {
        if (is_null($this->route('term'))) {
            return null;
        }

        return $this->term ??= Term::whereType($this->route('type'))->whereKey($this->route('term'))->firstOrFail();
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $term = $this->term();

        return [
            'name' => [$term ? 'sometimes' : 'required', 'string', 'max:255'],
            'slug' => ['sometimes', 'nullable', 'alpha_dash', 'lowercase', 'max:255', Rule::unique(Term::class, 'slug')->where('type', $this->route('type'))->ignore($term)],
            'description' => ['sometimes', 'nullable', 'string'],
            'parent_id' => TermType::get($this->route('type'))['hierarchical']
                ? ['sometimes', 'nullable', 'integer', Rule::in(array_keys($term ? $term->parentChoices() : Term::choices($this->route('type'))))]
                : ['missing'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['parent_id' => __('parent')];
    }
}
