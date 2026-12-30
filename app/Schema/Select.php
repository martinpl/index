<?php

namespace App\Schema;

use App\Schema\Concerns\CanBeLive;
use App\Schema\Concerns\HasPlaceholder;
use Closure;
use Illuminate\Validation\Rule;

class Select extends Field
{
    use CanBeLive;
    use HasPlaceholder;

    public string $view = 'schema.select';

    /**
     * @var array<int|string, string>|Closure(): array<int|string, string>
     */
    protected array|Closure $options = [];

    protected bool $clearable = false;

    /**
     * @param  array<int|string, string>|Closure(): array<int|string, string>  $options  Labels keyed by value.
     */
    public function options(array|Closure $options): static
    {
        $this->options = $options;

        return $this;
    }

    /**
     * The options, resolved once, as they may be queried.
     *
     * @return array<int|string, string>
     */
    public function getOptions(): array
    {
        return $this->options = value($this->options);
    }

    /**
     * Let the chosen option be cleared, choosing none.
     */
    public function clearable(bool $condition = true): static
    {
        $this->clearable = $condition;

        return $this;
    }

    public function isClearable(): bool
    {
        return $this->clearable;
    }

    /**
     * The options to choose from, after one choosing none, named by the placeholder, when the field is clearable.
     *
     * @return array<int|string, string>
     */
    public function getChoices(): array
    {
        return $this->clearable ? ['' => $this->placeholder ?? __('None')] + $this->getOptions() : $this->getOptions();
    }

    public function getRules(string $path): array
    {
        return [$path => ['nullable', Rule::in(array_keys($this->getOptions())), ...$this->rules]];
    }

    public function cast(mixed $value): ?string
    {
        return blank($value) ? null : (string) $value;
    }

    /**
     * The label of the chosen option.
     */
    public function format(mixed $value): ?string
    {
        return is_scalar($value) ? $this->getOptions()[(string) $value] ?? null : null;
    }
}
