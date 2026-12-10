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
    'assigned_by',
    'assigned_at',
    'assignment_instructions',
    'submitted_by_agronomist_at',
    'agronomist_decision',
    'agronomist_remarks',
    'reviewed_by',
    'reviewed_at',
    'admin_remarks',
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
            'assigned_by' => 'integer',
            'assigned_at' => 'datetime',
            'submitted_by_agronomist_at' => 'datetime',
            'reviewed_by' => 'integer',
            'reviewed_at' => 'datetime',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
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
            ->where('product_verifications.status', ProductVerificationStatus::ApprovedByAdmin->value)
            ->whereHas('agronomist', static fn (Builder $q): Builder => $q->where('agronomists.is_active', true));
    }

    public function isQualifiedForCustomerDisplay(): bool
    {
        return $this->is_current
            && $this->status === ProductVerificationStatus::ApprovedByAdmin
            && ($this->agronomist?->is_active ?? false);
    }
}
