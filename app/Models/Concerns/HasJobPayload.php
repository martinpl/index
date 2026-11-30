<?php

namespace App\Models\Concerns;

/**
 * Reads the payload the queue stores for a job.
 *
 * @property array<string, mixed> $payload
 */
trait HasJobPayload
{
    /**
     * The name of the job, like its class, as the queue displays it.
     */
    public function displayName(): string
    {
        return is_string($name = $this->payload['displayName'] ?? null) && $name !== '' ? $name : __('Unknown');
    }

    /**
     * The payload, formatted for reading.
     */
    public function formattedPayload(): string
    {
        return (string) json_encode($this->payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
