<?php

namespace App\Schema\Concerns;

trait HasPlaceholder
{
    public ?string $placeholder = null;

    /**
     * Show the given text while the field has no value.
     */
    public function placeholder(string $placeholder): static
    {
        $this->placeholder = $placeholder;

        return $this;
    }
}
