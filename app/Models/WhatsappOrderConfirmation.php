<?php

namespace App\Models;

use Database\Factories\WhatsappOrderConfirmationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'order_id',
    'customer_profile_id',
    'phone',
    'status',
    'attempts',
    'failure_reason',
    'claimed_at',
    'sent_at',
    'failed_at',
])]
class WhatsappOrderConfirmation extends Model
{
    /** @use HasFactory<WhatsappOrderConfirmationFactory> */
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_SENDING = 'sending';

    public const STATUS_SENT = 'sent';

    /** WhatsJet refused the message (or retries ran out): never retried automatically. */
    public const STATUS_FAILED = 'failed';

    /** Nothing to send to (no WhatsApp number on file) or order is not payable-confirmed. */
    public const STATUS_SKIPPED = 'skipped';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'claimed_at' => 'datetime',
            'sent_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function customerProfile(): BelongsTo
    {
        return $this->belongsTo(CustomerProfile::class);
    }
}
