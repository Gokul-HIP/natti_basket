<?php

namespace App\Enums;

enum ProductVerificationStatus: string
{
    case Assigned = 'assigned';
    case InReview = 'in_review';
    case SubmittedVerified = 'submitted_verified';
    case SubmittedNeedsReview = 'submitted_needs_review';
    case ReturnedByAdmin = 'returned_by_admin';
    case ApprovedByAdmin = 'approved_by_admin';
    case RejectedByAdmin = 'rejected_by_admin';
    case Reassigned = 'reassigned';

    // Legacy Phase 9 statuses retained for existing records
    case Pending = 'pending';
    case Verified = 'verified';
    case NeedsReview = 'needs_review';

    public function label(): string
    {
        return match ($this) {
            self::Assigned => 'Assigned',
            self::InReview => 'In Review',
            self::SubmittedVerified => 'Submitted — Verified',
            self::SubmittedNeedsReview => 'Submitted — Needs Review',
            self::ReturnedByAdmin => 'Returned by Admin',
            self::ApprovedByAdmin => 'Approved by Admin',
            self::RejectedByAdmin => 'Rejected by Admin',
            self::Reassigned => 'Reassigned',
            self::Pending => 'Pending',
            self::Verified => 'Verified (Legacy)',
            self::NeedsReview => 'Needs Review (Legacy)',
        };
    }

    public function badgeColor(): string
    {
        return match ($this) {
            self::Assigned, self::Pending => 'info',
            self::InReview => 'warning',
            self::SubmittedVerified => 'warning',
            self::SubmittedNeedsReview, self::RejectedByAdmin, self::NeedsReview => 'danger',
            self::ReturnedByAdmin => 'warning',
            self::ApprovedByAdmin, self::Verified => 'success',
            self::Reassigned => 'neutral',
        };
    }

    public function isActionableByAgronomist(): bool
    {
        return in_array($this, [
            self::Assigned,
            self::InReview,
            self::ReturnedByAdmin,
        ], true);
    }

    public function isAwaitingAdminDecision(): bool
    {
        return in_array($this, [
            self::SubmittedVerified,
            self::SubmittedNeedsReview,
        ], true);
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::Assigned->value => self::Assigned->label(),
            self::InReview->value => self::InReview->label(),
            self::SubmittedVerified->value => self::SubmittedVerified->label(),
            self::SubmittedNeedsReview->value => self::SubmittedNeedsReview->label(),
            self::ReturnedByAdmin->value => self::ReturnedByAdmin->label(),
            self::ApprovedByAdmin->value => self::ApprovedByAdmin->label(),
            self::RejectedByAdmin->value => self::RejectedByAdmin->label(),
            self::Reassigned->value => self::Reassigned->label(),
        ];
    }
}
