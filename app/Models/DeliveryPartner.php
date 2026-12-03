<?php

namespace App\Models;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\PartnerAvailabilityStatus;
use App\Enums\VehicleType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'user_id',
    'partner_code',
    'address',
    'profile_photo_path',
    'vehicle_type',
    'vehicle_registration_number',
    'joining_date',
    'availability_status',
    'auto_assign_enabled',
    'is_active',
    'created_by',
    'updated_by',
])]
class DeliveryPartner extends Model
{
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'vehicle_type' => VehicleType::class,
            'joining_date' => 'date',
            'availability_status' => PartnerAvailabilityStatus::class,
            'auto_assign_enabled' => 'boolean',
            'is_active' => 'boolean',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function serviceAreas(): BelongsToMany
    {
        return $this->belongsToMany(ServiceArea::class, 'delivery_partner_service_area')
            ->withPivot(['assigned_by'])
            ->withTimestamps();
    }

    public function storeLinks(): HasMany
    {
        return $this->hasMany(LocalStoreDeliveryPartner::class, 'delivery_partner_id')
            ->orderByDesc('is_active')
            ->orderByDesc('linked_at');
    }

    public function activeStoreLink(): HasOne
    {
        return $this->hasOne(LocalStoreDeliveryPartner::class, 'delivery_partner_id')
            ->where('local_store_delivery_partner.is_active', true);
    }

    public function stores(): BelongsToMany
    {
        return $this->belongsToMany(LocalStore::class, 'local_store_delivery_partner')
            ->using(LocalStoreDeliveryPartner::class)
            ->withPivot(['is_active', 'linked_by', 'unlinked_by', 'linked_at', 'unlinked_at', 'unlink_reason'])
            ->withTimestamps();
    }

    public function activeStore(): ?LocalStore
    {
        return $this->activeStoreLink?->localStore;
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('delivery_partners.is_active', true);
    }

    public function scopeEligibleProfile(Builder $query): Builder
    {
        return $query
            ->where('delivery_partners.is_active', true)
            ->where('delivery_partners.availability_status', PartnerAvailabilityStatus::Available->value)
            ->whereHas('user', static fn (Builder $u): Builder => $u->where('users.account_status', AccountStatus::Active->value));
    }

    /**
     * Scope delivery partners visible to the actor:
     * - Super Admin / Admin / Delivery Manager (global delivery-partners.view): all partners
     * - Local Store Manager (without global delivery-partners.view): only partners actively linked to their assigned_store_id
     * - Delivery Partner: only their own record
     */
    public function scopeAccessibleTo(Builder $query, User $actor): Builder
    {
        if ($actor->isCustomer()) {
            return $query->whereRaw('1 = 0');
        }

        if ($actor->isSuperAdmin()) {
            return $query;
        }

        if ($actor->hasRole(AdminRole::LocalStoreManager->value) && ! $actor->hasAnyRole([AdminRole::Admin->value, AdminRole::DeliveryManager->value])) {
            $assignedStoreId = $actor->staffProfile?->assigned_store_id;

            return $assignedStoreId !== null
                ? $query->whereHas('activeStoreLink', static fn (Builder $q): Builder => $q->where('local_store_id', $assignedStoreId))
                : $query->whereRaw('1 = 0');
        }

        if ($actor->can('delivery-partners.view')) {
            return $query;
        }

        if ($actor->can('delivery-partners.workspace')) {
            return $query->where('delivery_partners.user_id', $actor->id);
        }

        return $query->whereRaw('1 = 0');
    }
}
