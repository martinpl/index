<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Generates the slug when the model is saved without one, unique within its type, from its name unless the model's
 * `defaultSlug()` says otherwise.
 */
trait HasSlug
{
    public static function bootHasSlug(): void
    {
        static::saving(function (Model $model): void {
            if (blank($model->slug)) {
                $model->slug = $model->uniqueSlug($model->defaultSlug());
            }
        });
    }

    /**
     * The slug the model gets when saved without one, before it is made unique: its name, by default.
     */
    public function defaultSlug(): string
    {
        return Str::slug($this->name);
    }

    /**
     * The given slug, suffixed with the first free number when another model of the type has it, e.g. `news-2`.
     */
    public function uniqueSlug(string $slug): string
    {
        $taken = $this->newQueryWithoutScopes()
            ->whereType($this->type)
            ->when($this->exists, fn (Builder $query) => $query->whereKeyNot($this->getKey()))
            ->where(fn (Builder $query) => $query->where('slug', $slug)->orWhereLike('slug', "$slug-%"))
            ->pluck('slug');

        $candidate = $slug;

        for ($number = 2; $taken->contains($candidate); $number++) {
            $candidate = "$slug-$number";
        }

        return $candidate;
    }
}
