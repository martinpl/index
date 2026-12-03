<?php

namespace App\Schema;

use App\Schema\Concerns\HasSchema;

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
}
