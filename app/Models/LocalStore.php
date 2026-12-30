<?php

namespace App\Models;

use App\Enums\AdminRole;
use App\Enums\StorePartnerAssignmentMode;
use App\Services\Auth\MobileNumberNormalizer;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'store_code',
    'name',
    'contact_person',
    'mobile_number',
    'email',
    'address',
    'city_id',
    'area_id',
    'is_active',
    'auto_assign_enabled',
    'partner_assignment_mode',
    'created_by',
    'updated_by',
])]
class LocalStore extends Model
{
    use HasFactory;

    protected function mobileNumber(): Attribute
    {
        return Attribute::set(fn (mixed $value): ?string => app(MobileNumberNormalizer::class)->forStorage($value));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'city_id' => 'integer',
            'area_id' => 'integer',
            'is_active' => 'boolean',
            'auto_assign_enabled' => 'boolean',
            'partner_assignment_mode' => StorePartnerAssignmentMode::class,
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function serviceAreas(): BelongsToMany
    {
        return $this->belongsToMany(ServiceArea::class, 'local_store_service_area')
            ->withPivot(['assigned_by'])
            ->withTimestamps();
    }

    public function staffProfiles(): HasMany
    {
        return $this->hasMany(StaffProfile::class, 'assigned_store_id');
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class, 'local_store_id');
    }

    public function partnerLinks(): HasMany
    {
        return $this->hasMany(LocalStoreDeliveryPartner::class, 'local_store_id');
    }

    public function activePartnerLinks(): HasMany
    {
        return $this->hasMany(LocalStoreDeliveryPartner::class, 'local_store_id')
            ->where('local_store_delivery_partner.is_active', true);
    }

    public function deliveryPartners(): BelongsToMany
    {
        return $this->belongsToMany(DeliveryPartner::class, 'local_store_delivery_partner')
            ->using(LocalStoreDeliveryPartner::class)
            ->withPivot(['is_active', 'linked_by', 'unlinked_by', 'linked_at', 'unlinked_at', 'unlink_reason'])
            ->withTimestamps();
    }

    public function activeDeliveryPartners(): BelongsToMany
    {
        return $this->deliveryPartners()->wherePivot('is_active', true);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('local_stores.is_active', true);
    }

    public function storeInventories(): HasMany
    {
        return $this->hasMany(StoreInventory::class, 'local_store_id');
    }

    public function inventoryMovements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class, 'local_store_id');
    }

    /**
     * Scope stores accessible to the actor:
     * - Super Admin / Admin / Delivery Manager (global local-stores.view): all stores
     * - Local Store Manager (local-stores.view-own only): strictly their assigned_store_id
     */
    public function scopeAccessibleTo(Builder $query, User $actor): Builder
    {
        if ($actor->isCustomer()) {
            return $query->whereRaw('1 = 0');
        }

        if ($actor->isSuperAdmin() || $actor->can('local-stores.view')) {
            return $query;
        }

        if ($actor->hasRole(AdminRole::LocalStoreManager->value) && $actor->can('local-stores.view-own')) {
            $assignedStoreId = $actor->staffProfile?->assigned_store_id;

            return $assignedStoreId !== null
                ? $query->where('local_stores.id', $assignedStoreId)
                : $query->whereRaw('1 = 0');
        }

        return $query->whereRaw('1 = 0');
    }
}
