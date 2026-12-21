<?php

namespace App\Models;

use App\Enums\AccountStatus;
use App\Enums\ContactChannel;
use App\Enums\CustomerType;
use App\Enums\RegistrationSource;
use App\Services\Auth\MobileNumberNormalizer;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'user_id',
    'customer_code',
    'customer_type',
    'registration_source',
    'alternate_mobile_number',
    'preferred_contact_method',
    'date_of_birth',
    'profile_photo',
    'referred_by',
])]
class CustomerProfile extends Model
{
    use HasFactory, SoftDeletes;

    protected function alternateMobileNumber(): Attribute
    {
        return Attribute::set(fn (mixed $value): ?string => app(MobileNumberNormalizer::class)->forStorage($value));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'customer_type' => CustomerType::class,
            'registration_source' => RegistrationSource::class,
            'preferred_contact_method' => ContactChannel::class,
            'date_of_birth' => 'date',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function referrer(): BelongsTo
    {
        return $this->belongsTo(self::class, 'referred_by');
    }

    public function referrals(): HasMany
    {
        return $this->hasMany(self::class, 'referred_by');
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(CustomerAddress::class);
    }

    public function defaultAddress(): HasOne
    {
        return $this->hasOne(CustomerAddress::class)
            ->where('is_default', true)
            ->where('is_active', true);
    }

    public function notes(): HasMany
    {
        return $this->hasMany(CustomerNote::class)->latest('created_at');
    }

    public function preference(): HasOne
    {
        return $this->hasOne(CustomerPreference::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * Account status always delegates to the shared User identity.
     */
    public function resolvedStatus(): AccountStatus
    {
        return $this->user?->resolvedStatus() ?? AccountStatus::Active;
    }
}
