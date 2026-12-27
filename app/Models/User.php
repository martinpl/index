<?php

namespace App\Models;

use App\Facades\Plugin;
use App\Facades\Theme;
use App\Models\Concerns\BelongsToSite;
use App\Models\Concerns\HasMeta;
use App\Models\Concerns\HasRoles;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    use BelongsToSite;

    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    use HasMeta, HasRoles;

    protected static function booted(): void
    {
        static::deleted(fn (User $user) => $user->tokens()->delete());
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * @return HasMany<UserMeta, $this>
     */
    public function meta(): HasMany
    {
        return $this->hasMany(UserMeta::class);
    }

    public function metaLocations(): array
    {
        return ['user'];
    }

    /**
     * @return HasMany<Entry, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(Entry::class);
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        $initials = Str::initials($this->name, true);

        return Str::length($initials) > 1
            ? Str::substr($initials, 0, 1).Str::substr($initials, -1)
            : $initials;
    }

    /**
     * Determine if the user may manage the sites, which their account with the same email does on the main site.
     */
    public function canManageSites(): bool
    {
        if (Site::current()?->isMain() ?? true) {
            return $this->can('sites.manage');
        }

        return (bool) Site::find(1)?->execute(
            fn (): ?bool => static::query()->firstWhere('email', $this->email)?->can('sites.manage'),
        );
    }

    /**
     * Determine if the user may see, download and delete the log files, which every site shares, so only on the main site.
     */
    public function canManageLogs(): bool
    {
        return Site::current()?->isMain() && $this->can('logs.manage');
    }

    /**
     * The user's notifications of the app and of the active packages, latest first, in the notifications table of the site, as
     * those of a package are hidden, and left unread, while it is inactive.
     *
     * @return MorphMany<DatabaseNotification, $this>
     */
    public function notifications(): MorphMany
    {
        $owners = ['core', ...Plugin::activeOwners()->keys(), ...Theme::activeOwners()->keys()];

        return $this->morphMany(DatabaseNotification::class, 'notifiable')
            ->whereIn('owner', $owners)
            ->latest();
    }
}
