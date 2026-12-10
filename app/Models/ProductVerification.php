<?php

namespace App\Models;

use App\Enums\ProductVerificationStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'product_id',
    'agronomist_id',
    'status',
    'verified_at',
    'verification_note',
    'document_disk',
    'document_path',
    'document_original_name',
    'is_current',
    'created_by',
    'updated_by',
])]
class ProductVerification extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'product_id' => 'integer',
            'agronomist_id' => 'integer',
            'status' => ProductVerificationStatus::class,
            'verified_at' => 'date',
            'is_current' => 'boolean',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function agronomist(): BelongsTo
    {
        return $this->belongsTo(Agronomist::class, 'agronomist_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function scopeQualifiedForDisplay(Builder $query): Builder
    {
        return $query
            ->where('product_verifications.is_current', true)
            ->where('product_verifications.status', ProductVerificationStatus::Verified->value)
            ->whereHas('agronomist', static fn (Builder $q): Builder => $q->where('agronomists.is_active', true));
    }

    public function isQualifiedForCustomerDisplay(): bool
    {
        return $this->is_current
            && $this->status === ProductVerificationStatus::Verified
            && ($this->agronomist?->is_active ?? false);
    }
}
