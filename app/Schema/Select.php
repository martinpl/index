<?php

namespace App\Schema;

use Closure;
use Illuminate\Validation\Rule;

class Select extends Field
{
    public string $view = 'schema.select';

    /**
     * @var array<string, string>|Closure(): array<string, string>
     */
    protected array|Closure $options = [];

    protected bool $searchable = false;

    protected bool $live = false;

    /**
     * The text shown while no option is chosen, or null for a generic one.
     */
    public ?string $placeholder = null;

    /**
     * @param  array<string, string>|Closure(): array<string, string>  $options  Labels keyed by value.
     */
    public function options(array|Closure $options): static
    {
        $this->options = $options;

        return $this;
    }

    /**
     * @return array<string, string>
     */
    public function getOptions(): array
    {
        return value($this->options);
    }

    public function placeholder(string $placeholder): static
    {
        $this->placeholder = $placeholder;

        return $this;
    }

    /**
     * Let the options be searched, for long lists.
     */
    public function searchable(bool $condition = true): static
    {
        $this->searchable = $condition;

        return $this;
    }

    public function isSearchable(): bool
    {
        return $this->searchable;
    }

    /**
     * Send the option as soon as it is chosen, for what the page shows by it, like the layout around the blocks being edited.
     */
    public function live(bool $condition = true): static
    {
        $this->live = $condition;

        return $this;
    }

    public function isLive(): bool
    {
        return $this->live;
    }

    public function getRules(string $path): array
    {
        return [$path => ['nullable', Rule::in(array_keys($this->getOptions())), ...$this->rules]];
    }

    public function cast(mixed $value): ?string
    {
        return blank($value) ? null : (string) $value;
    }
}
