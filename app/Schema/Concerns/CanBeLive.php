<?php

namespace App\Schema\Concerns;

trait CanBeLive
{
    protected bool $live = false;

    /**
     * Send the value as soon as it is chosen, for what the page shows by it, like the layout around the blocks being edited.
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
}
