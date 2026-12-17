<?php

namespace App\Services;

use App\Enums\AdminNotificationType;
use App\Enums\ProductVerificationStatus;
use App\Events\AdminOperationalAlertOccurred;
use App\Models\Agronomist;
use App\Models\Product;
use App\Models\ProductVerification;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ProductVerificationService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Stage 1 (Admin): Assign or reassign a product to an eligible active agronomist with portal access.
     *
     * @throws ValidationException
     */
    public function assignProduct(User $actor, Product $product, Agronomist $agronomist, ?string $instructions = null): ProductVerification
    {
        Gate::forUser($actor)->authorize('assign', ProductVerification::class);

        if (! $agronomist->is_active) {
            throw ValidationException::withMessages(['agronomist_id' => 'Inactive agronomists cannot receive new product assignments.']);
        }

        if (! $agronomist->hasActivePortalAccount()) {
            throw ValidationException::withMessages(['agronomist_id' => 'Selected agronomist must have an active portal account before assignment.']);
        }

        $cleanInstructions = trim((string) $instructions) ?: null;

        $result = DB::transaction(function () use ($actor, $product, $agronomist, $cleanInstructions): array {
            $existingCurrent = ProductVerification::query()
                ->where('product_id', $product->id)
                ->where('is_current', true)
                ->lockForUpdate()
                ->first();

            $isReassignment = $existingCurrent !== null;
            $previousStatus = $existingCurrent?->status?->value;
            $previousAgronomistId = $existingCurrent?->agronomist_id;

            if ($existingCurrent !== null) {
                $nextHistoricalStatus = in_array($existingCurrent->status, [
                    ProductVerificationStatus::ApprovedByAdmin,
                    ProductVerificationStatus::RejectedByAdmin,
                    ProductVerificationStatus::SubmittedNeedsReview,
                    ProductVerificationStatus::SubmittedVerified,
                ], true)
                    ? $existingCurrent->status
                    : ProductVerificationStatus::Reassigned;

                $existingCurrent->update([
                    'is_current' => false,
                    'status' => $nextHistoricalStatus,
                    'updated_by' => $actor->id,
                ]);
            }

            $created = ProductVerification::query()->create([
                'product_id' => $product->id,
                'agronomist_id' => $agronomist->id,
                'status' => ProductVerificationStatus::Assigned,
                'is_current' => true,
                'assigned_by' => $actor->id,
                'assigned_at' => now(),
                'assignment_instructions' => $cleanInstructions,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            return [
                'verification' => $created->load(['product', 'agronomist', 'assignedBy']),
                'is_reassignment' => $isReassignment,
                'previous_status' => $previousStatus,
                'previous_agronomist_id' => $previousAgronomistId,
            ];
        }, 5);

        /** @var ProductVerification $verification */
        $verification = $result['verification'];

        $this->auditLogger->log(
            action: $result['is_reassignment'] ? 'product_verification.reassigned' : 'product_verification.assigned',
            subject: $verification,
            targetLabel: "{$product->sku} — {$agronomist->name}",
            previousState: $result['is_reassignment']
                ? ['agronomist_id' => $result['previous_agronomist_id'], 'status' => $result['previous_status']]
                : null,
            newState: [
                'product_id' => $product->id,
                'agronomist_id' => $agronomist->id,
                'status' => $verification->status->value,
            ],
            reason: $cleanInstructions,
        );

        return $verification;
    }

    /**
     * Stage 2 (Agronomist): Mark an assigned product as In Review.
     *
     * @throws ValidationException|AuthorizationException
     */
    public function startReview(User $actor, ProductVerification $verification): ProductVerification
    {
        if (! $actor->can('agronomist.view-assigned')) {
            throw new AuthorizationException('You do not have permission to review assigned products.');
        }

        $agronomist = $this->resolveAuthorizedAgronomist($actor, $verification);

        if ($verification->status === ProductVerificationStatus::InReview) {
            return $verification;
        }

        if ($verification->status !== ProductVerificationStatus::Assigned) {
            throw ValidationException::withMessages(['status' => 'Only newly assigned products can be moved into review.']);
        }

        $updated = DB::transaction(function () use ($actor, $verification): ProductVerification {
            $locked = ProductVerification::query()->lockForUpdate()->findOrFail($verification->id);
            $locked->update([
                'status' => ProductVerificationStatus::InReview,
                'updated_by' => $actor->id,
            ]);

            return $locked->fresh(['product', 'agronomist']);
        }, 5);

        $this->auditLogger->log(
            action: 'product_verification.in_review',
            subject: $updated,
            targetLabel: "{$updated->product->sku} — {$agronomist->name}",
            previousState: ['status' => ProductVerificationStatus::Assigned->value],
            newState: ['status' => ProductVerificationStatus::InReview->value],
        );

        return $updated;
    }

    /**
     * Stage 2 (Agronomist): Submit a Verified recommendation or Needs Review decision.
     *
     * @param  array{path: string, original_name: string}|null  $documentSpec
     *
     * @throws ValidationException|AuthorizationException
     */
    public function submitAgronomistDecision(
        User $actor,
        ProductVerification $verification,
        string $decision,
        ?string $remarks = null,
        ?array $documentSpec = null,
    ): ProductVerification {
        if (! $actor->can('agronomist.submit-review')) {
            throw new AuthorizationException('You do not have permission to submit agronomist reviews.');
        }

        if (! in_array($decision, ['verified', 'needs_review'], true)) {
            throw ValidationException::withMessages(['decision' => 'Invalid verification decision selected.']);
        }

        $cleanRemarks = trim((string) $remarks) ?: null;
        if ($decision === 'needs_review' && $cleanRemarks === null) {
            throw ValidationException::withMessages(['remarks' => 'Mandatory remarks are required when submitting Needs Review.']);
        }

        $agronomist = $this->resolveAuthorizedAgronomist($actor, $verification);

        $result = DB::transaction(function () use ($actor, $verification, $decision, $cleanRemarks, $documentSpec): array {
            $locked = ProductVerification::query()->lockForUpdate()->findOrFail($verification->id);

            if (! $locked->is_current) {
                throw ValidationException::withMessages(['verification' => 'This assignment is no longer active.']);
            }

            if (! $locked->status->isActionableByAgronomist()) {
                throw ValidationException::withMessages(['verification' => 'A verification decision has already been submitted or finalized for this assignment.']);
            }

            $previousStatus = $locked->status->value;
            $nextStatus = $decision === 'verified'
                ? ProductVerificationStatus::SubmittedVerified
                : ProductVerificationStatus::SubmittedNeedsReview;

            $locked->update([
                'status' => $nextStatus,
                'agronomist_decision' => $decision,
                'agronomist_remarks' => $cleanRemarks,
                'verification_note' => $cleanRemarks,
                'submitted_by_agronomist_at' => now(),
                'document_disk' => $documentSpec !== null ? CatalogueMediaService::DISK : $locked->document_disk,
                'document_path' => $documentSpec['path'] ?? $locked->document_path,
                'document_original_name' => $documentSpec['original_name'] ?? $locked->document_original_name,
                'updated_by' => $actor->id,
            ]);

            return [
                'verification' => $locked->fresh(['product', 'agronomist']),
                'previous_status' => $previousStatus,
            ];
        }, 5);

        /** @var ProductVerification $updated */
        $updated = $result['verification'];

        $this->auditLogger->log(
            action: $decision === 'verified'
                ? 'product_verification.submitted_verified'
                : 'product_verification.submitted_needs_review',
            subject: $updated,
            targetLabel: "{$updated->product->sku} — {$agronomist->name}",
            previousState: ['status' => $result['previous_status']],
            newState: [
                'status' => $updated->status->value,
                'decision' => $decision,
                'product_id' => $updated->product_id,
                'agronomist_id' => $agronomist->id,
                'is_resubmission' => $result['previous_status'] === ProductVerificationStatus::ReturnedByAdmin->value,
            ],
            reason: $cleanRemarks,
        );

        AdminOperationalAlertOccurred::dispatch(
            type: AdminNotificationType::AgronomistDecisionSubmitted,
            title: 'Agronomist decision submitted',
            message: "{$agronomist->name} submitted {$decision} for {$updated->product->sku}.",
            actionUrl: route('admin.product-verifications.index'),
            relatedType: ProductVerification::class,
            relatedId: $updated->id,
            meta: [
                'decision' => $decision,
                'product_id' => $updated->product_id,
                'agronomist_id' => $agronomist->id,
            ],
            dedupeKey: 'agronomist.decision_submitted:'.$updated->id.':'.$updated->status->value,
        );

        return $updated;
    }

    /**
     * Stage 3 (Admin): Final approval of a Submitted — Verified submission.
     *
     * @throws ValidationException
     */
    public function adminApprove(User $actor, ProductVerification $verification, ?string $remarks = null): ProductVerification
    {
        Gate::forUser($actor)->authorize('approve', $verification);

        $cleanRemarks = trim((string) $remarks) ?: null;

        $result = DB::transaction(function () use ($actor, $verification, $cleanRemarks): array {
            $locked = ProductVerification::query()->with(['product', 'agronomist'])->lockForUpdate()->findOrFail($verification->id);

            if (! $locked->is_current) {
                throw ValidationException::withMessages(['verification' => 'Only the current verification assignment can be approved.']);
            }

            if ($locked->status === ProductVerificationStatus::SubmittedNeedsReview) {
                throw ValidationException::withMessages(['verification' => 'A Needs Review submission cannot be directly approved. Correct the product and reassign for a new review.']);
            }

            if ($locked->status !== ProductVerificationStatus::SubmittedVerified) {
                throw ValidationException::withMessages(['verification' => 'Only a Submitted — Verified submission can receive final admin approval.']);
            }

            if (! ($locked->agronomist?->is_active ?? false)) {
                throw ValidationException::withMessages(['agronomist_id' => 'Cannot approve verification linked to an inactive agronomist.']);
            }

            $previousStatus = $locked->status->value;

            $locked->update([
                'status' => ProductVerificationStatus::ApprovedByAdmin,
                'verified_at' => now()->toDateString(),
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'admin_remarks' => $cleanRemarks,
                'updated_by' => $actor->id,
            ]);

            return [
                'verification' => $locked->fresh(['product', 'agronomist', 'reviewedBy']),
                'previous_status' => $previousStatus,
            ];
        }, 5);

        /** @var ProductVerification $updated */
        $updated = $result['verification'];

        $this->auditLogger->log(
            action: 'product_verification.approved_by_admin',
            subject: $updated,
            targetLabel: "{$updated->product->sku} — {$updated->agronomist->name}",
            previousState: ['status' => $result['previous_status']],
            newState: [
                'status' => $updated->status->value,
                'product_id' => $updated->product_id,
                'agronomist_id' => $updated->agronomist_id,
            ],
            reason: $cleanRemarks,
        );

        return $updated;
    }

    /**
     * Stage 3 (Admin): Return a Verified submission to the agronomist for further review.
     *
     * @throws ValidationException
     */
    public function adminReturn(User $actor, ProductVerification $verification, string $remarks): ProductVerification
    {
        Gate::forUser($actor)->authorize('reject', $verification);

        $cleanRemarks = trim($remarks);
        if ($cleanRemarks === '') {
            throw ValidationException::withMessages(['admin_remarks' => 'Mandatory remarks are required when returning a submission.']);
        }

        $result = DB::transaction(function () use ($actor, $verification, $cleanRemarks): array {
            $locked = ProductVerification::query()->with(['product', 'agronomist'])->lockForUpdate()->findOrFail($verification->id);

            if (! $locked->is_current || ! $locked->status->isAwaitingAdminDecision()) {
                throw ValidationException::withMessages(['verification' => 'Only a current submitted verification awaiting admin decision can be returned for further review.']);
            }

            $previousStatus = $locked->status->value;

            $locked->update([
                'status' => ProductVerificationStatus::ReturnedByAdmin,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'admin_remarks' => $cleanRemarks,
                'updated_by' => $actor->id,
            ]);

            return [
                'verification' => $locked->fresh(['product', 'agronomist', 'reviewedBy']),
                'previous_status' => $previousStatus,
            ];
        }, 5);

        /** @var ProductVerification $updated */
        $updated = $result['verification'];

        $this->auditLogger->log(
            action: 'product_verification.returned_by_admin',
            subject: $updated,
            targetLabel: "{$updated->product->sku} — {$updated->agronomist->name}",
            previousState: ['status' => $result['previous_status']],
            newState: [
                'status' => $updated->status->value,
                'product_id' => $updated->product_id,
                'agronomist_id' => $updated->agronomist_id,
            ],
            reason: $cleanRemarks,
        );

        return $updated;
    }

    /**
     * Stage 3 (Admin): Reject a submitted verification with mandatory remarks.
     *
     * @throws ValidationException
     */
    public function adminReject(User $actor, ProductVerification $verification, string $remarks): ProductVerification
    {
        Gate::forUser($actor)->authorize('reject', $verification);

        $cleanRemarks = trim($remarks);
        if ($cleanRemarks === '') {
            throw ValidationException::withMessages(['admin_remarks' => 'Mandatory remarks are required when rejecting a submission.']);
        }

        $result = DB::transaction(function () use ($actor, $verification, $cleanRemarks): array {
            $locked = ProductVerification::query()->with(['product', 'agronomist'])->lockForUpdate()->findOrFail($verification->id);

            if (! $locked->is_current || ! $locked->status->isAwaitingAdminDecision()) {
                throw ValidationException::withMessages(['verification' => 'Only a current submitted verification can be rejected.']);
            }

            $previousStatus = $locked->status->value;

            $locked->update([
                'status' => ProductVerificationStatus::RejectedByAdmin,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'admin_remarks' => $cleanRemarks,
                'updated_by' => $actor->id,
            ]);

            return [
                'verification' => $locked->fresh(['product', 'agronomist', 'reviewedBy']),
                'previous_status' => $previousStatus,
            ];
        }, 5);

        /** @var ProductVerification $updated */
        $updated = $result['verification'];

        $this->auditLogger->log(
            action: 'product_verification.rejected_by_admin',
            subject: $updated,
            targetLabel: "{$updated->product->sku} — {$updated->agronomist->name}",
            previousState: ['status' => $result['previous_status']],
            newState: [
                'status' => $updated->status->value,
                'product_id' => $updated->product_id,
                'agronomist_id' => $updated->agronomist_id,
            ],
            reason: $cleanRemarks,
        );

        return $updated;
    }

    /**
     * @return list<string>
     */
    public function allReferencedDocumentPaths(): array
    {
        return ProductVerification::query()
            ->whereNotNull('document_path')
            ->pluck('document_path')
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @throws AuthorizationException|ValidationException
     */
    private function resolveAuthorizedAgronomist(User $actor, ProductVerification $verification): Agronomist
    {
        $agronomist = $actor->agronomistProfile()->first();

        if ($agronomist === null || ! $agronomist->hasActivePortalAccount()) {
            throw new AuthorizationException('Your agronomist portal account is inactive or not linked.');
        }

        if ($verification->agronomist_id !== $agronomist->id) {
            throw new AuthorizationException('You are not assigned to this product verification.');
        }

        if (! $verification->is_current) {
            throw ValidationException::withMessages(['verification' => 'This assignment is no longer current.']);
        }

        return $agronomist;
    }
}
