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

    protected ?string $showWhen = null;
    
    protected bool $popover = false;

    protected ?string $owner = null;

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

    /**
     * Show the field only while the field of the given name next to it is turned on or filled, like the options of a toggle,
     * switching as it changes. Unlike with `visible()`, its value is still validated and saved, so it is kept while hidden,
     * and the field is shown when the value is not valid.
     */
    public function showWhen(string $field): static
    {
        $this->showWhen = $field;

        return $this;
    }

    public function getShowWhen(): ?string
    {
        return $this->showWhen;
    }

    /**
     * Show only the label and the value of the field, opening the field in a popover, like the status in the editor of
     * entries, for fields holding a short text or an option.
     */
    public function popover(bool $condition = true): static
    {
        $this->popover = $condition;

        return $this;
    }

    public function isPopover(): bool
    {
        return $this->popover;
    }

    /**
     * Store the setting of the field as owned by the given package, e.g. `plugins/blog`, instead of the owner of the settings
     * page, for fields that plugins add to the pages of others, so the setting is deleted with the data of the plugin.
     */
    public function owner(string $owner): static
    {
        $this->owner = $owner;

        return $this;
    }

    public function getOwner(): ?string
    {
        return $this->owner;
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
     * Normalize a submitted or stored value into the plain one to store and to show in the JSON API, the one the field holds
     * unless they differ, like dates, which are serialized in UTC.
     */
    public function serialize(mixed $value): mixed
    {
        return $this->cast($value);
    }

    /**
     * The text showing the value to people, or null for none, even for a value that is not valid, as it may be shown before
     * it is validated.
     */
    public function format(mixed $value): ?string
    {
        return is_scalar($value) && filled($value) ? (string) $value : null;
    }

    /**
     * Read or store the value of the field otherwise than as the meta of the model named after it, like the role a page is
     * assigned to: `get` reads it from the model, even one being added, and `set` stores the serialized value for the model,
     * given both and the owner of the meta schema holding the field.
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
     * Store the serialized value of the field for the model: by its accessor, or as the meta of the model named after the
     * field, owned by the given owner, forgetting an empty value and the default one, which is read when none is stored, so
     * models follow the default when it changes.
     */
    public function store(Entry|Term|User $model, mixed $value, string $owner): void
    {
        if ($this->set) {
            ($this->set)($model, $value, $owner);

            return;
        }

        $isDefault = $value === $this->serialize($this->getDefault());

        $model->setMeta($this->name, $isDefault ? null : $value, $owner);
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
