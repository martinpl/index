<?php

namespace Database\Factories;

use App\Models\FailedJob;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;

/**
 * @extends Factory<FailedJob>
 */
class FailedJobFactory extends Factory
{
    /**
     * @return array{uuid: string, connection: string, queue: string, payload: array<string, mixed>, exception: string, failed_at: \DateTimeInterface}
     */
    public function definition(): array
    {
        $payload = JobFactory::payload('App\\Jobs\\'.Str::studly(implode(' ', fake()->words(2))));

        return [
            'uuid' => $payload['uuid'],
            'connection' => 'database',
            'queue' => 'default',
            'payload' => $payload,
            'exception' => "RuntimeException: Something went wrong in /app/Jobs/Job.php:12\nStack trace:\n#0 {main}",
            'failed_at' => Date::now(),
        ];
    }

    public function named(string $displayName): static
    {
        return $this->state(function () use ($displayName): array {
            $payload = JobFactory::payload($displayName);

            return ['uuid' => $payload['uuid'], 'payload' => $payload];
        });
    }
}
