<?php

namespace App\Schema;

use App\Schema\Concerns\HasPlaceholder;

class Text extends Field
{
    use HasPlaceholder;

    public string $view = 'schema.text';

    public string $type = 'text';

    /**
     * Render the input as another text-like type, such as `email` or `url`.
     */
    public function type(string $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function cast(mixed $value): ?string
    {
        return blank($value) ? null : (string) $value;
    }
}
