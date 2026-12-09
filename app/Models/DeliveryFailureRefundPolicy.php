<?php

namespace App\Models;

use App\Enums\DeliveryFailureReason;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeliveryFailureRefundPolicy extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'failure_reason',
        'label',
        'refund_percentage',
        'is_active',
        'notes',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'failure_reason' => DeliveryFailureReason::class,
            'refund_percentage' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function updatedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
