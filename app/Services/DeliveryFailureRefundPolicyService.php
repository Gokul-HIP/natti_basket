<?php

namespace App\Services;

use App\Enums\DeliveryFailureReason;
use App\Models\DeliveryFailureRefundPolicy;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class DeliveryFailureRefundPolicyService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @return Collection<int, DeliveryFailureRefundPolicy>
     */
    public function allPolicies(): Collection
    {
        return DeliveryFailureRefundPolicy::query()
            ->orderBy('id')
            ->get();
    }

    public function updatePolicy(
        User $actor,
        DeliveryFailureRefundPolicy $policy,
        int $refundPercentage,
        bool $isActive,
        ?string $notes = null,
    ): DeliveryFailureRefundPolicy {
        Gate::forUser($actor)->authorize('manageRefundPolicy', Order::class);

        if ($refundPercentage < 0 || $refundPercentage > 100) {
            throw ValidationException::withMessages([
                'refund_percentage' => 'Refund percentage must be between 0 and 100.',
            ]);
        }

        $previous = [
            'refund_percentage' => $policy->refund_percentage,
            'is_active' => $policy->is_active,
            'notes' => $policy->notes,
        ];

        $updated = DB::transaction(function () use ($actor, $policy, $refundPercentage, $isActive, $notes): DeliveryFailureRefundPolicy {
            $locked = DeliveryFailureRefundPolicy::query()
                ->whereKey($policy->id)
                ->lockForUpdate()
                ->firstOrFail();

            $locked->update([
                'refund_percentage' => $refundPercentage,
                'is_active' => $isActive,
                'notes' => $notes !== null ? trim($notes) : null,
                'updated_by' => $actor->id,
            ]);

            return $locked->fresh();
        }, 5);

        $this->auditLogger->log(
            action: 'orders.refund_policy_updated',
            subject: $updated,
            targetLabel: $updated->failure_reason->value,
            previousState: $previous,
            newState: [
                'refund_percentage' => $updated->refund_percentage,
                'is_active' => $updated->is_active,
                'notes' => $updated->notes,
            ],
            reason: $notes,
        );

        return $updated;
    }

    public function percentageForFailureReason(DeliveryFailureReason $reason): int
    {
        $policy = DeliveryFailureRefundPolicy::query()
            ->where('failure_reason', $reason->value)
            ->where('is_active', true)
            ->first();

        if ($policy !== null) {
            return (int) $policy->refund_percentage;
        }

        return match ($reason) {
            DeliveryFailureReason::StoreDamaged,
            DeliveryFailureReason::DeliveryPartnerDelay,
            DeliveryFailureReason::ShortExpiry => 100,
            DeliveryFailureReason::CustomerUnavailable,
            DeliveryFailureReason::CustomerRefused,
            DeliveryFailureReason::AddressIssue => 0,
        };
    }
}
