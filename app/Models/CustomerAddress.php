<?php

namespace App\Models;

use App\Enums\AddressType;
use App\Enums\ServiceAreaMatchType;
use App\Services\Auth\MobileNumberNormalizer;
use App\Support\ServiceabilityQuery;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'customer_profile_id',
    'address_type',
    'address_label',
    'recipient_name',
    'recipient_mobile',
    'alternate_mobile',
    'address_line_1',
    'address_line_2',
    'landmark',
    'latitude',
    'longitude',
    'location_source',
    'location_set_at',
    'city_id',
    'area_id',
    'pincode_id',
    'service_area_id',
    'service_area_match_type',
    'service_area_linked_by',
    'service_area_linked_at',
    'city',
    'area',
    'pincode',
    'delivery_instructions',
    'is_default',
    'is_active',
])]
class CustomerAddress extends Model
{
    use HasFactory, SoftDeletes;

    protected function recipientMobile(): Attribute
    {
        return Attribute::set(fn (mixed $value): ?string => app(MobileNumberNormalizer::class)->forStorage($value));
    }

    protected function alternateMobile(): Attribute
    {
        return Attribute::set(fn (mixed $value): ?string => app(MobileNumberNormalizer::class)->forStorage($value));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'address_type' => AddressType::class,
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'location_set_at' => 'datetime',
            'city_id' => 'integer',
            'area_id' => 'integer',
            'pincode_id' => 'integer',
            'service_area_id' => 'integer',
            'service_area_match_type' => ServiceAreaMatchType::class,
            'service_area_linked_by' => 'integer',
            'service_area_linked_at' => 'datetime',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function customerProfile(): BelongsTo
    {
        return $this->belongsTo(CustomerProfile::class);
    }

    public function serviceArea(): BelongsTo
    {
        return $this->belongsTo(ServiceArea::class);
    }

    public function cityRecord(): BelongsTo
    {
        return $this->belongsTo(City::class, 'city_id');
    }

    public function areaRecord(): BelongsTo
    {
        return $this->belongsTo(Area::class, 'area_id');
    }

    public function linkedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'service_area_linked_by');
    }

    public function requiresServiceAreaReview(): bool
    {
        return $this->service_area_id === null;
    }

    public function isServiceable(): bool
    {
        if ($this->service_area_id === null) {
            return false;
        }

        return ServiceabilityQuery::isServiceAreaServiceable($this->serviceArea);
    }

    public function serviceabilityStatus(): string
    {
        if ($this->service_area_id === null) {
            return 'needs_review';
        }

        return $this->isServiceable() ? 'serviceable' : 'inactive_service_area';
    }

    /**
     * Display label falling back to address type label.
     */
    public function displayLabel(): string
    {
        if (is_string($this->address_label) && trim($this->address_label) !== '') {
            return trim($this->address_label);
        }

        return $this->address_type instanceof AddressType
            ? $this->address_type->label()
            : 'Address';
    }

    /**
     * Format single-line summary for tables and dispatch cards.
     */
    public function formattedAddress(): string
    {
        $parts = array_filter([
            $this->address_line_1,
            $this->address_line_2,
            $this->landmark ? "Near {$this->landmark}" : null,
            $this->area,
            $this->city,
            $this->pincode,
        ], static fn (?string $part): bool => is_string($part) && trim($part) !== '');

        return implode(', ', $parts);
    }
}
