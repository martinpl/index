<?php

namespace App\Schema;

/**
 * Lists its tabs in a side navigation, showing one at a time, with their values held among the values of its parent.
 */
final class Tabs extends Layout
{
    public string $view = 'schema.tabs';

    public static function make(): static
    {
        return new self;
    }

    /**
     * The visible tabs holding any visible component.
     *
     * @return list<Tab>
     */
    public function getTabs(): array
    {
        return array_values(array_filter(
            $this->getSchema(),
            fn (Component $component): bool => $component instanceof Tab && $component->getSchema() !== [],
        ));
    }
}
