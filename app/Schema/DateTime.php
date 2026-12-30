<?php

namespace App\Schema;

use App\Schema\Concerns\CanBeLive;
use App\Schema\Concerns\HasPlaceholder;
use Carbon\CarbonImmutable;

/**
 * A date and time, held in the timezone of the site as the browser takes it, like `2026-12-29T18:30:00`, and stored in UTC,
 * like `2026-12-29T17:30:00Z`.
 */
class DateTime extends Field
{
    use CanBeLive;
    use HasPlaceholder;

    public string $view = 'schema.date-time';

    public function getRules(string $path): array
    {
        return [$path => ['nullable', 'date', ...$this->rules]];
    }

    public function cast(mixed $value): ?string
    {
        return $this->toDate($value)?->inTimezone()->format('Y-m-d\TH:i:s');
    }

    public function serialize(mixed $value): ?string
    {
        return $this->toDate($value)?->toIso8601ZuluString();
    }

    public function format(mixed $value): ?string
    {
        return $this->toDate($value)?->toDateTimeFormat();
    }

    /**
     * The date the value stands for, in the timezone of the site unless it names its own, or null when it is not a date.
     */
    protected function toDate(mixed $value): ?CarbonImmutable
    {
        if ($value instanceof CarbonImmutable) {
            return $value;
        }

        if (! is_string($value) || strtotime($value) === false) {
            return null;
        }

        return CarbonImmutable::parse($value, setting('timezone', config('app.timezone')));
    }
}
