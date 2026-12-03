<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

#[Fillable([
    'local_store_id',
    'delivery_partner_id',
    'is_active',
    'linked_by',
    'unlinked_by',
    'linked_at',
    'unlinked_at',
    'unlink_reason',
])]
class LocalStoreDeliveryPartner extends Pivot
{
    public $incrementing = true;

    protected $table = 'local_store_delivery_partner';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'local_store_id' => 'integer',
            'delivery_partner_id' => 'integer',
            'is_active' => 'boolean',
            'linked_by' => 'integer',
            'unlinked_by' => 'integer',
            'linked_at' => 'datetime',
            'unlinked_at' => 'datetime',
        ];
    }

    public function localStore(): BelongsTo
    {
        return $this->belongsTo(LocalStore::class, 'local_store_id');
    }

    public function deliveryPartner(): BelongsTo
    {
        return $this->belongsTo(DeliveryPartner::class, 'delivery_partner_id');
    }

    public function linkedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'linked_by');
    }

    public function unlinkedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'unlinked_by');
    }
}
