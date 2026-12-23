<?php

namespace App\Models;

use App\Enums\ReferralStatus;
use Database\Factories\ReferralFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One customer referring another. The referred customer can only ever be referred once.
 */
#[Fillable([
    'referrer_id',
    'referred_user_id',
    'code_used',
    'status',
    'first_order_id',
    'referrer_reward_paise',
    'referred_reward_paise',
    'rejected_reason',
    'qualified_at',
    'rewarded_at',
])]
class Referral extends Model
{
    /** @use HasFactory<ReferralFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'referrer_id' => 'integer',
            'referred_user_id' => 'integer',
            'status' => ReferralStatus::class,
            'first_order_id' => 'integer',
            'referrer_reward_paise' => 'integer',
            'referred_reward_paise' => 'integer',
            'qualified_at' => 'datetime',
            'rewarded_at' => 'datetime',
        ];
    }

    public function referrer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referrer_id');
    }

    public function referredUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referred_user_id');
    }

    public function firstOrder(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'first_order_id');
    }
}
