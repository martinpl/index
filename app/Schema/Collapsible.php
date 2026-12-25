<?php

namespace App\Schema;

/**
 * Groups components collapsed under its label, with their values held among the values of its parent.
 */
final class Collapsible extends Layout
{
    public string $view = 'schema.collapsible';

    public function __construct(public string $label) {}

    public static function make(string $label): static
    {
        return new self($label);
    }
}
