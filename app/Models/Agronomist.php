<?php

namespace App\Models;

use App\Enums\ProductVerificationStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'agronomist_code',
    'name',
    'qualification',
    'short_bio',
    'credentials',
    'photo_disk',
    'photo_path',
    'photo_original_name',
    'is_active',
    'created_by',
    'updated_by',
])]
class Agronomist extends Model
{
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    public function verifications(): HasMany
    {
        return $this->hasMany(ProductVerification::class, 'agronomist_id');
    }

    public function currentVerifiedProducts(): HasMany
    {
        return $this->hasMany(ProductVerification::class, 'agronomist_id')
            ->where('is_current', true)
            ->where('status', ProductVerificationStatus::Verified->value);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('agronomists.is_active', true);
    }
}
