<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSite;
use App\Models\Concerns\HasJobPayload;
use Carbon\CarbonInterface;
use Database\Factories\JobFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A job waiting on, or being run from, the site's database queue.
 *
 * @property int $id
 * @property string $queue
 * @property array<string, mixed> $payload
 * @property int $attempts
 * @property CarbonInterface|null $reserved_at
 * @property CarbonInterface $available_at
 * @property CarbonInterface $created_at
 */
#[Fillable(['queue', 'payload', 'attempts', 'reserved_at', 'available_at', 'created_at'])]
class Job extends Model
{
    use BelongsToSite;

    /** @use HasFactory<JobFactory> */
    use HasFactory;

    use HasJobPayload;

    public $timestamps = false;

    protected $table = 'jobs';

    /**
     * The queue stores its times as Unix timestamps.
     */
    protected $dateFormat = 'U';

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'reserved_at' => 'datetime',
            'available_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    /**
     * Whether a worker has picked the job up and is running it.
     */
    public function isRunning(): bool
    {
        return $this->reserved_at !== null;
    }

    /**
     * Whether the job waits for a later time before a worker may run it.
     */
    public function isDelayed(): bool
    {
        return ! $this->isRunning() && $this->available_at->isFuture();
    }

    public function queuedAt(): CarbonInterface
    {
        return $this->created_at;
    }

    /**
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function pending(Builder $query): void
    {
        $query->whereNull($query->qualifyColumn('reserved_at'));
    }

    /**
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function running(Builder $query): void
    {
        $query->whereNotNull($query->qualifyColumn('reserved_at'));
    }
}
