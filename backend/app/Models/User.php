<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable, SoftDeletes;

    public const STATUS_ACTIVE = 'active';
    public const STATUS_SUSPENDED = 'suspended';
    public const STATUS_DELETION_REQUESTED = 'deletion_requested';

    protected string $guard_name = 'web';

    protected $attributes = ['status' => self::STATUS_ACTIVE, 'locale' => 'en'];

    protected $fillable = ['name', 'phone', 'email', 'password', 'locale', 'avatar_path'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'profile_hidden' => 'boolean',
            'also_tenant' => 'boolean',
            'phone_verified_at' => 'datetime',
            'email_verified_at' => 'datetime',
            'deletion_requested_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function ownerProfile(): HasOne
    {
        return $this->hasOne(OwnerProfile::class);
    }

    /** Signed up only to find a roommate: must say yes to "also register as a tenant" before contacting owners. */
    public function needsTenantRegistration(): bool
    {
        return $this->signup_as === 'roommate' && ! $this->also_tenant;
    }

    /** What this person uses the site for, shown on their account: roommate and/or tenant. */
    public function seekerTypes(): array
    {
        return array_values(array_filter([
            ($this->signup_as === 'roommate' || $this->roommateProfile()->exists()) ? 'roommate' : null,
            ($this->hasRole('tenant') && ! $this->needsTenantRegistration()) ? 'tenant' : null,
        ]));
    }

    public function tenantProfile(): HasOne
    {
        return $this->hasOne(TenantProfile::class);
    }

    protected static function booted(): void
    {
        // Keep listings' owner_hidden flag in sync so public search needn't join users.
        // Also covers "Hide my profile" (profile_hidden): the user's listings go off the site, nothing is deleted.
        $sync = function (User $u) {
            Property::withTrashed()->where('user_id', $u->id)->update(['owner_hidden' => $u->hidesListings()]);
        };
        static::saved(fn (User $u) => ($u->wasChanged('status') || $u->wasChanged('profile_hidden')) && $sync($u));
        static::deleted($sync);
        static::restored($sync);
    }

    /** Whether this user's listings must stay off the public site. */
    public function hidesListings(): bool
    {
        return $this->status !== self::STATUS_ACTIVE || $this->trashed() || (bool) $this->profile_hidden;
    }

    public function properties(): HasMany
    {
        return $this->hasMany(Property::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function roommateProfile(): HasOne
    {
        return $this->hasOne(RoommateProfile::class);
    }

    public function favourites(): HasMany
    {
        return $this->hasMany(Favourite::class);
    }

    /** "Ramesh K." — the only form of a user's name shown to other users. */
    public function displayName(): string
    {
        $parts = preg_split('/\s+/', trim((string) $this->name)) ?: [];
        if (! $parts || $parts[0] === '') {
            return 'User';
        }

        return $parts[0].(isset($parts[1]) ? ' '.mb_substr($parts[1], 0, 1).'.' : '');
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function isAdmin(): bool
    {
        return $this->hasAnyRole(['admin', 'super_admin']);
    }

    /** Phone masked for any display where the full number is not authorised. */
    public function maskedPhone(): string
    {
        return substr($this->phone, 0, 2).str_repeat('*', max(strlen($this->phone) - 4, 0)).substr($this->phone, -2);
    }
}
