<?php

namespace App\Casts;

use App\Enums\EntryStatusContract;
use App\Facades\EntryType;
use App\Models\Entry;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Database\Eloquent\SerializesCastableAttributes;
use Illuminate\Database\Eloquent\Model;

use function Illuminate\Support\enum_value;

/**
 * Stores the status of an entry by its key, reading it as the status its entry type lists, like `CommentStatus::Pending`,
 * or as its key when it lists no such status, like that of an entry of a deactivated plugin.
 *
 * @implements CastsAttributes<EntryStatusContract|string, EntryStatusContract|string>
 */
class AsEntryStatus implements CastsAttributes, SerializesCastableAttributes
{
    /**
     * The status depends on the type of the entry, which may be set after it.
     */
    public bool $withoutObjectCaching = true;

    /**
     * Cast the given value.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): EntryStatusContract|string|null
    {
        if (is_null($value)) {
            return null;
        }

        $type = $attributes['type'] ?? ($model instanceof Entry ? $model::$type ?? null : null);

        return EntryType::status((string) $type, $value);
    }

    /**
     * Prepare the given value for storage.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return enum_value($value);
    }

    /**
     * The key of the status in the array form of the entry.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function serialize(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return enum_value($value);
    }
}
