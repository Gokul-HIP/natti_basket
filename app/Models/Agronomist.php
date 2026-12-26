<?php

namespace App\Models;

use App\Enums\AccountStatus;
use App\Enums\ProductVerificationStatus;
use App\Services\CatalogueMediaService;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

#[Fillable([
    'user_id',
    'agronomist_code',
    'name',
    'qualification',
    'short_bio',
    'credentials',
    'photo_disk',
    'photo_path',
    'photo_original_name',
    'is_active',
    'portal_access_enabled',
    'account_invited_at',
    'account_suspended_at',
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
            'user_id' => 'integer',
            'is_active' => 'boolean',
            'portal_access_enabled' => 'boolean',
            'account_invited_at' => 'datetime',
            'account_suspended_at' => 'datetime',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function verifications(): HasMany
    {
        return $this->hasMany(ProductVerification::class, 'agronomist_id');
    }

    public function currentVerifiedProducts(): HasMany
    {
        return $this->hasMany(ProductVerification::class, 'agronomist_id')
            ->where('is_current', true)
            ->where('status', ProductVerificationStatus::ApprovedByAdmin->value);
    }

    public function scopePortalEligible(Builder $query): Builder
    {
        return $query
            ->where('agronomists.is_active', true)
            ->where('agronomists.portal_access_enabled', true)
            ->whereNotNull('agronomists.user_id')
            ->whereHas('user', static fn (Builder $q): Builder => $q->where('users.account_status', AccountStatus::Active->value));
    }

    public function hasActivePortalAccount(): bool
    {
        $this->loadMissing('user');

        return $this->is_active
            && $this->portal_access_enabled
            && $this->user !== null
            && $this->user->canAuthenticate();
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

    /**
     * Root-relative URL for this agronomist's photo served via the given media route,
     * independent of APP_URL. Returns null when no path is stored or the file is missing.
     */
    public function photoUrlFor(string $routeName = 'admin.catalogue.media'): ?string
    {
        $path = $this->photo_path;
        if (! is_string($path) || $path === '') {
            return null;
        }

        if (! Storage::disk(CatalogueMediaService::DISK)->exists($path)) {
            return null;
        }

        return route($routeName, ['path' => $path], false);
    }

    public function getPhotoUrlAttribute(): ?string
    {
        return $this->photoUrlFor('admin.catalogue.media');
    }
}
