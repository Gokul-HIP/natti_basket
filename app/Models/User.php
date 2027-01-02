<?php

namespace App\Models;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\CustomerRole;
use App\Services\Auth\MobileNumberNormalizer;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

#[Fillable([
    'name',
    'email',
    'mobile_number',
    'password',
    'account_status',
    'email_verified_at',
    'mobile_verified_at',
    'last_login_at',
    'last_login_ip',
    'password_changed_at',
    'terms_accepted_at',
    'terms_version',
    'notification_sound_enabled',
    'profile_photo_path',
])]
#[Hidden([
    'password',
    'remember_token',
    'two_factor_secret',
    'two_factor_recovery_codes',
])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'mobile_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password_changed_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'password' => 'hashed',
            'account_status' => AccountStatus::class,
            'notification_sound_enabled' => 'boolean',
        ];
    }

    /**
     * Every write stores the canonical +91XXXXXXXXXX form.
     */
    protected function mobileNumber(): Attribute
    {
        return Attribute::set(fn (mixed $value): ?string => app(MobileNumberNormalizer::class)->forStorage($value));
    }

    /**
     * Match users by mobile number in the canonical form AND the legacy stored forms
     * (10-digit, 91XXXXXXXXXX, +91XXXXXXXXXX), so rows that have not been cleaned up are still found.
     * Input that is not a valid Indian mobile number only matches an identical stored value.
     */
    public function scopeWhereMobileNumber(Builder $query, ?string $raw): Builder
    {
        $variants = app(MobileNumberNormalizer::class)->lookupVariants($raw);

        if ($variants === []) {
            $exact = trim((string) $raw);

            return $exact === '' ? $query->whereRaw('1 = 0') : $query->where('mobile_number', $exact);
        }

        return $query->whereIn('mobile_number', $variants);
    }

    /**
     * Associated staff operational profile.
     */
    public function staffProfile(): HasOne
    {
        return $this->hasOne(StaffProfile::class);
    }

    /**
     * Associated customer profile (at most one per user).
     */
    public function customerProfile(): HasOne
    {
        return $this->hasOne(CustomerProfile::class);
    }

    /**
     * Associated delivery partner operational profile (at most one per user).
     */
    public function deliveryPartnerProfile(): HasOne
    {
        return $this->hasOne(DeliveryPartner::class);
    }

    /**
     * Associated agronomist profile (at most one per user).
     */
    public function agronomistProfile(): HasOne
    {
        return $this->hasOne(Agronomist::class, 'user_id');
    }

    /**
     * Audit log entries authored by this user.
     */
    public function authoredAuditLogs(): HasMany
    {
        return $this->hasMany(AdminAuditLog::class, 'actor_id');
    }

    /**
     * Customer wishlist entries.
     */
    public function wishlists(): HasMany
    {
        return $this->hasMany(Wishlist::class);
    }

    /**
     * Authenticated storefront cart (one per customer user).
     */
    public function cart(): HasOne
    {
        return $this->hasOne(Cart::class);
    }

    /**
     * Customer wallet (created lazily by WalletService).
     */
    public function wallet(): HasOne
    {
        return $this->hasOne(Wallet::class);
    }

    /**
     * Scope users who belong to operational staff (have a staff profile or any staff role).
     */
    public function scopeOperationalStaff(Builder $query): Builder
    {
        return $query->where(function (Builder $sub): void {
            $sub->whereHas('staffProfile')
                ->orWhereHas('roles', fn (Builder $roleQuery) => $roleQuery->whereIn('name', AdminRole::values()));
        });
    }

    /**
     * Scope users who belong to the customer directory.
     */
    public function scopeCustomers(Builder $query): Builder
    {
        return $query->whereHas('customerProfile');
    }

    /**
     * Whether this user account is allowed to authenticate.
     */
    public function canAuthenticate(): bool
    {
        $status = $this->account_status;

        if (! $status instanceof AccountStatus) {
            return true;
        }

        return $status->canAuthenticate();
    }

    /**
     * Normalized account status enum instance.
     */
    public function resolvedStatus(): AccountStatus
    {
        return $this->account_status instanceof AccountStatus
            ? $this->account_status
            : AccountStatus::Active;
    }

    /**
     * Root-relative URL for the user's uploaded profile photo, if present.
     */
    public function profilePhotoUrl(): ?string
    {
        $path = $this->profile_photo_path;
        if (! is_string($path) || $path === '') {
            return null;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://') || str_starts_with($path, '/')) {
            return $path;
        }

        return '/storage/'.ltrim($path, '/');
    }

    /**
     * Generate uppercase initials for avatar fallbacks.
     */
    public function initials(): string
    {
        $words = preg_split('/\s+/', trim($this->name)) ?: [];
        $initials = '';

        foreach (array_slice($words, 0, 2) as $word) {
            if ($word !== '') {
                $initials .= mb_strtoupper(mb_substr($word, 0, 1));
            }
        }

        return $initials !== '' ? $initials : 'NB';
    }

    /**
     * Resolve the user's primary operational role label safely.
     */
    public function primaryRoleLabel(): string
    {
        try {
            $role = $this->getRoleNames()->first();

            return is_string($role) && $role !== '' ? $role : 'Operations Staff';
        } catch (\Throwable) {
            return 'Operations Staff';
        }
    }

    /**
     * Determine whether the user holds the Super Admin role.
     */
    public function isSuperAdmin(): bool
    {
        try {
            return $this->hasRole(AdminRole::SuperAdmin->value);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Determine whether the user is classified as a customer identity (non-staff).
     */
    public function isCustomer(): bool
    {
        try {
            return $this->hasRole(CustomerRole::Customer->value) && ! $this->hasAnyRole(AdminRole::values());
        } catch (\Throwable) {
            return false;
        }
    }
}
