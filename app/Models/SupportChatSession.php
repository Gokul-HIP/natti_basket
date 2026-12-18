<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\SupportChatSessionFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupportChatSession extends Model
{
    /** @use HasFactory<SupportChatSessionFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'support_ticket_id',
        'started_at',
        'expires_at',
        'started_by',
        'extension_count',
        'last_extended_by',
        'last_extended_at',
        'expired_at',
        'ended_at',
        'ended_reason',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'support_ticket_id' => 'integer',
            'started_at' => 'datetime',
            'expires_at' => 'datetime',
            'started_by' => 'integer',
            'extension_count' => 'integer',
            'last_extended_by' => 'integer',
            'last_extended_at' => 'datetime',
            'expired_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(SupportTicket::class, 'support_ticket_id');
    }

    public function starter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    public function extender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'last_extended_by');
    }

    /**
     * Sessions that have not been ended (they may still be past expires_at).
     *
     * @param  Builder<SupportChatSession>  $query
     * @return Builder<SupportChatSession>
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('ended_at');
    }

    public function isOpen(): bool
    {
        return $this->ended_at === null;
    }

    /**
     * Server time is the only authority: callers pass no client clock.
     */
    public function hasExpired(?CarbonInterface $at = null): bool
    {
        return $this->expires_at->lte($at ?? now());
    }

    public function isActive(?CarbonInterface $at = null): bool
    {
        return $this->isOpen() && ! $this->hasExpired($at);
    }

    public function remainingSeconds(?CarbonInterface $at = null): int
    {
        if (! $this->isOpen()) {
            return 0;
        }

        return max(0, (int) ($at ?? now())->diffInSeconds($this->expires_at, false));
    }
}
