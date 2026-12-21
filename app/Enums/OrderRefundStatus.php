<?php

namespace App\Enums;

enum OrderRefundStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Processing = 'processing';
    case ReconciliationRequired = 'reconciliation_required';
    case Processed = 'processed';
    case Failed = 'failed';
    case Rejected = 'rejected';

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::Pending->value => 'Pending Approval',
            self::Approved->value => 'Approved',
            self::Processing->value => 'Processing',
            self::ReconciliationRequired->value => 'Uncertain — Reconcile',
            self::Processed->value => 'Refunded',
            self::Failed->value => 'Failed',
            self::Rejected->value => 'Rejected',
        ];
    }

    public function label(): string
    {
        return self::options()[$this->value] ?? $this->value;
    }

    /**
     * Shopper-facing label; never exposes gateway or reconciliation internals.
     */
    public function customerLabel(): string
    {
        return match ($this) {
            self::Pending, self::Approved => 'Requested',
            self::Processing, self::ReconciliationRequired, self::Failed => 'Processing',
            self::Processed => 'Refunded',
            self::Rejected => 'Not approved',
        };
    }

    /**
     * Failed refunds keep their reservation until they are retried or rejected,
     * so a retry can never push the refunded total past the captured amount.
     */
    public function reservesCapturedAmount(): bool
    {
        return $this !== self::Rejected;
    }

    /**
     * @return list<self>
     */
    public static function reservingStatuses(): array
    {
        return array_values(array_filter(self::cases(), static fn (self $status): bool => $status->reservesCapturedAmount()));
    }

    /**
     * Failed → Processed is only reachable from gateway evidence (reconcile or webhook).
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Pending => [self::Approved, self::Processing, self::Rejected],
            self::Approved => [self::Processing, self::Rejected],
            self::Processing => [self::Processed, self::Failed, self::ReconciliationRequired],
            self::ReconciliationRequired => [self::Processed, self::Failed],
            self::Failed => [self::Processing, self::Processed, self::Rejected],
            self::Processed, self::Rejected => [],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedTransitions(), true);
    }

    public function isTerminal(): bool
    {
        return $this->allowedTransitions() === [];
    }

    public function badgeColor(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Approved => 'info',
            self::Processing => 'info',
            self::ReconciliationRequired => 'warning',
            self::Processed => 'success',
            self::Failed => 'danger',
            self::Rejected => 'neutral',
        };
    }
}
