<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSite;
use App\Models\Concerns\HasJobPayload;
use Carbon\CarbonInterface;
use Database\Factories\FailedJobFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;

/**
 * A job of the site's queues that failed, kept so it may be retried.
 *
 * @property int $id
 * @property string $uuid
 * @property string $connection
 * @property string $queue
 * @property array<string, mixed> $payload
 * @property string $exception
 * @property CarbonInterface $failed_at
 */
#[Fillable(['uuid', 'connection', 'queue', 'payload', 'exception', 'failed_at'])]
class FailedJob extends Model
{
    use BelongsToSite;

    /** @use HasFactory<FailedJobFactory> */
    use HasFactory;

    use HasJobPayload;

    public $timestamps = false;

    protected $table = 'failed_jobs';

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'failed_at' => 'datetime',
        ];
    }

    /**
     * When the job was pushed onto the queue, which the queue keeps in its payload.
     */
    public function queuedAt(): ?CarbonInterface
    {
        return is_numeric($timestamp = $this->payload['createdAt'] ?? null) ? Date::createFromTimestamp((int) $timestamp) : null;
    }

    /**
     * The class and message of the exception the job failed with, like `ConnectionException: Connection timed out`, leaving out
     * the namespace of the class, the file it was thrown in and its stack trace.
     */
    public function error(): string
    {
        $line = Str::of($this->exception)->before("\n")->trim()->replaceMatches('/ in \S+:\d+$/', '');

        if (! $line->contains(': ')) {
            return $line->toString();
        }

        return class_basename($line->before(': ')->toString()).': '.$line->after(': ');
    }
}
