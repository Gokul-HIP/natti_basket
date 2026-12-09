<?php

namespace App\Models;

use App\Enums\OrderReturnStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrderReturn extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'return_code',
        'order_id',
        'local_store_id',
        'status',
        'initiated_by',
        'initiated_at',
        'completed_at',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => OrderReturnStatus::class,
            'initiated_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function localStore(): BelongsTo
    {
        return $this->belongsTo(LocalStore::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderReturnItem::class);
    }

    public function operations(): HasMany
    {
        return $this->hasMany(OrderReturnOperation::class)->orderByDesc('id');
    }

    public function initiatedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'initiated_by');
    }
}
