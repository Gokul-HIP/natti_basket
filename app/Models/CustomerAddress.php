<?php

namespace App\Models;

use App\Enums\AddressType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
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
    'city_id',
    'area_id',
    'pincode_id',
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

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'address_type' => AddressType::class,
            'city_id' => 'integer',
            'area_id' => 'integer',
            'pincode_id' => 'integer',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function customerProfile(): BelongsTo
    {
        return $this->belongsTo(CustomerProfile::class);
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
