<?php

namespace App\Schema;

use Illuminate\Contracts\Support\MessageBag;
use Illuminate\Support\Str;

/**
 * Groups components under a labeled tab of `Tabs`, with their values held among the values of its parent.
 */
class Tab extends Layout
{
    public string $view = 'schema.tab';

    protected ?string $label = null;

    protected ?string $description = null;

    final public function __construct(public string $key) {}

    public static function make(string $key): static
    {
        return new static($key);
    }

    public function label(string $label): static
    {
        $this->label = $label;

        return $this;
    }

    public function getLabel(): string
    {
        return $this->label ?? Str::headline($this->key);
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

    /**
     * The id of the tab rendered among the values at the given path.
     */
    public function id(string $path): string
    {
        return Str::slug(str_replace('.', '-', "$path.tab.$this->key"));
    }

    /**
     * Whether any field of the tab, or a value nested in it, has errors among the values at the given path.
     */
    public function hasErrors(MessageBag $errors, string $path): bool
    {
        return collect($errors->keys())->contains(fn (string $key): bool => collect($this->getFields())
            ->contains(fn (Field $field): bool => $key === "$path.$field->name" || str_starts_with($key, "$path.$field->name.")));
    }
}
