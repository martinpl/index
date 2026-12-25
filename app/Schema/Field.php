<?php

namespace App\Schema;

use App\Models\Entry;
use App\Models\Term;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\Rule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;

abstract class Field extends Component
{
    protected ?string $label = null;

    protected ?string $description = null;

    protected mixed $default = null;

    /**
     * @var list<string|ValidationRule|Rule>
     */
    protected array $rules = [];

    /**
     * Reads the value of the field from a model, instead of its meta, see `accessor()`.
     */
    protected ?Closure $get = null;

    /**
     * Stores the value of the field for a model, instead of as its meta, see `accessor()`.
     */
    protected ?Closure $set = null;

    final public function __construct(public string $name) {}

    public static function make(string $name): static
    {
        return new static($name);
    }

    public function label(string $label): static
    {
        $this->label = $label;

        return $this;
    }

    public function getLabel(): string
    {
        return $this->label ?? Str::headline($this->name);
    }

    public function description(string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function default(mixed $default): static
    {
        $this->default = $default;

        return $this;
    }

    public function getDefault(): mixed
    {
        return value($this->default);
    }

    /**
     * @param  string|ValidationRule|Rule|array<int, string|ValidationRule|Rule>  ...$rules
     */
    public function rules(string|ValidationRule|Rule|array ...$rules): static
    {
        $this->rules = [...$this->rules, ...collect($rules)->flatten()->flatMap(
            fn (string|ValidationRule|Rule $rule): array => is_string($rule) ? explode('|', $rule) : [$rule]
        )];

        return $this;
    }

    public function required(): static
    {
        return $this->rules('required');
    }

    public function isRequired(): bool
    {
        return in_array('required', $this->rules, true);
    }

    /**
     * The validation rules of the field and its descendants, keyed by their path.
     *
     * @return array<string, list<string|ValidationRule|Rule>>
     */
    public function getRules(string $path): array
    {
        return [$path => ['nullable', ...$this->rules]];
    }

    /**
     * The validation attribute names of the field and its descendants, keyed by their path.
     *
     * @return array<string, string>
     */
    public function getValidationAttributes(string $path): array
    {
        return [$path => Str::lower($this->getLabel())];
    }

    public function getFields(): array
    {
        return [$this];
    }

    /**
     * Normalize a submitted or stored value into the value the field holds.
     */
    public function cast(mixed $value): mixed
    {
        return $value;
    }

    /**
     * Read or store the value of the field otherwise than as the meta of the model named after it, like the role a page is
     * assigned to: `get` reads it from the model, even one being added, and `set` stores the cast value for the model, given
     * both and the owner of the meta schema holding the field.
     */
    public function accessor(?Closure $get = null, ?Closure $set = null): static
    {
        $this->get = $get;
        $this->set = $set;

        return $this;
    }

    /**
     * The value of the field for the model: read by its accessor, or the meta of the model named after the field, none for
     * a model being added.
     */
    public function retrieve(Entry|Term|User $model): mixed
    {
        if ($this->get) {
            return ($this->get)($model);
        }

        return $model->exists ? $model->getMeta($this->name) : null;
    }

    /**
     * Store the cast value of the field for the model: by its accessor, or as the meta of the model named after the field,
     * owned by the given owner, forgetting an empty value.
     */
    public function store(Entry|Term|User $model, mixed $value, string $owner): void
    {
        if ($this->set) {
            ($this->set)($model, $value, $owner);

            return;
        }

        $model->setMeta($this->name, $value, $owner);
    }

    /**
     * The IDs of the files of the file library the given value of the field holds, so the file library knows where its files are used,
     * none unless the field chooses files, like the file picker, or holds fields that do.
     *
     * @return list<int>
     */
    public function getFileIds(mixed $value): array
    {
        return [];
    }

    /**
     * The id of the input rendered for the given path.
     */
    public function id(string $path): string
    {
        return Str::slug(str_replace('.', '-', $path));
    }
}
