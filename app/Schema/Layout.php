<?php

namespace App\Schema;

use App\Schema\Concerns\HasSchema;
use Illuminate\Contracts\Support\MessageBag;

/**
 * Arranges child components, with their values held among the values of its parent, and sets its own width.
 */
abstract class Layout extends Component
{
    use HasSchema;

    public function getFields(): array
    {
        return $this->getChildFields();
    }

    /**
     * Whether any field of the component, or a value nested in it, has errors among the values at the given path.
     */
    public function hasErrors(MessageBag $errors, string $path): bool
    {
        return collect($errors->keys())->contains(fn (string $key): bool => collect($this->getFields())
            ->contains(fn (Field $field): bool => $key === "$path.$field->name" || str_starts_with($key, "$path.$field->name.")));
    }
}
