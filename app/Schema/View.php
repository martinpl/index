<?php

namespace App\Schema;

use Closure;

/**
 * Shows a view of its own among the components of a schema, holding no value, like the terms of an entry in its editor.
 */
final class View extends Component
{
    public string $view = 'schema.view';

    /**
     * @var array<string, mixed>|Closure(): array<string, mixed>
     */
    protected array|Closure $data = [];

    public function __construct(public string $name) {}

    public static function make(string $name): static
    {
        return new self($name);
    }

    /**
     * Pass the data to the view, resolved only once it shows when given as a closure, as schemas are also made without showing
     * them.
     *
     * @param  array<string, mixed>|Closure(): array<string, mixed>  $data
     */
    public function with(array|Closure $data): static
    {
        $this->data = $data;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function getData(): array
    {
        return value($this->data);
    }

    public function getFields(): array
    {
        return [];
    }
}
