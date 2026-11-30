<?php

namespace Database\Factories;

use App\Models\Job;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;

/**
 * @extends Factory<Job>
 */
class JobFactory extends Factory
{
    /**
     * @return array{queue: string, payload: array<string, mixed>, attempts: int, reserved_at: null, available_at: \DateTimeInterface, created_at: \DateTimeInterface}
     */
    public function definition(): array
    {
        return [
            'queue' => 'default',
            'payload' => static::payload('App\\Jobs\\'.Str::studly(implode(' ', fake()->words(2)))),
            'attempts' => 0,
            'reserved_at' => null,
            'available_at' => Date::now(),
            'created_at' => Date::now(),
        ];
    }

    /**
     * The payload the queue stores for a job of the given class.
     *
     * @return array<string, mixed>
     */
    public static function payload(string $displayName): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'displayName' => $displayName,
            'job' => 'Illuminate\\Queue\\CallQueuedHandler@call',
            'maxTries' => null,
            'maxExceptions' => null,
            'failOnTimeout' => false,
            'backoff' => null,
            'timeout' => null,
            'retryUntil' => null,
            'data' => ['commandName' => $displayName, 'command' => 'O:'.strlen($displayName).':"'.$displayName.'":0:{}'],
            'createdAt' => Date::now()->getTimestamp(),
        ];
    }

    public function named(string $displayName): static
    {
        return $this->state(['payload' => static::payload($displayName)]);
    }

    /**
     * A job a worker is running.
     */
    public function running(): static
    {
        return $this->state(['reserved_at' => Date::now(), 'attempts' => 1]);
    }

    /**
     * A job waiting for a later time before a worker may run it.
     */
    public function delayed(): static
    {
        return $this->state(['available_at' => Date::now()->addHour()]);
    }
}
