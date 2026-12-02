<?php

namespace App\Models;

use App\Support\ServiceabilityQuery;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'area_id',
    'pincode',
    'delivery_charge_paise',
    'daily_capacity',
    'is_active',
])]
class ServiceArea extends Model
{
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'area_id' => 'integer',
            'delivery_charge_paise' => 'integer',
            'daily_capacity' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function customerAddresses(): HasMany
    {
        return $this->hasMany(CustomerAddress::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('service_areas.is_active', true);
    }

    public function scopeServiceable(Builder $query): Builder
    {
        return ServiceabilityQuery::applyServiceableFilter($query);
    }

    public function isServiceable(): bool
    {
        return ServiceabilityQuery::isServiceAreaServiceable($this);
    }

    /**
     * Resolve effective delivery charge metadata without assuming free delivery when NULL.
     *
     * @return array{
     *     amount_paise: ?int,
     *     is_free: bool,
     *     is_configured: bool,
     *     source: string,
     *     label: string
     * }
     */
    public function resolvedDeliveryCharge(): array
    {
        return ServiceabilityQuery::resolveDeliveryCharge($this);
    }

    public function formattedCapacity(): string
    {
        return $this->daily_capacity === null
            ? 'Unlimited'
            : "{$this->daily_capacity} / day";
    }
}
