<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class OrderAssignmentHistory extends Model
{
    public const UPDATED_AT = null;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'order_id',
        'assignment_type',
        'previous_store_id',
        'new_store_id',
        'previous_partner_id',
        'new_partner_id',
        'selection_mode',
        'reason',
        'actor_user_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Order assignment history records are immutable.');
        });

        static::deleting(function (): void {
            throw new LogicException('Order assignment history records cannot be deleted.');
        });
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function previousStore(): BelongsTo
    {
        return $this->belongsTo(LocalStore::class, 'previous_store_id');
    }

    public function newStore(): BelongsTo
    {
        return $this->belongsTo(LocalStore::class, 'new_store_id');
    }

    public function previousPartner(): BelongsTo
    {
        return $this->belongsTo(DeliveryPartner::class, 'previous_partner_id');
    }

    public function newPartner(): BelongsTo
    {
        return $this->belongsTo(DeliveryPartner::class, 'new_partner_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
