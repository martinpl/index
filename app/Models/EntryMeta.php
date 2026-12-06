<?php

namespace App\Models;

use Database\Factories\EntryMetaFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EntryMeta extends Meta
{
    /** @use HasFactory<EntryMetaFactory> */
    use HasFactory;

    protected $table = 'entry_meta';

    protected static function booted(): void
    {
        static::saved(FileUsage::recordMeta(...));
        static::deleted(FileUsage::recordMeta(...));
    }

    /**
     * @return BelongsTo<Entry, $this>
     */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(Entry::class);
    }
}
