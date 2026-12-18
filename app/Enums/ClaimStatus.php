<?php

namespace App\Enums;

enum ClaimStatus: string
{
    case Submitted = 'submitted';
    case UnderReview = 'under_review';
    case InfoRequested = 'info_requested';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Paid = 'paid';

    public function label(): string
    {
        return match ($this) {
            self::Submitted => 'Submitted',
            self::UnderReview => 'Under review',
            self::InfoRequested => 'Information requested',
            self::Approved => 'Approved',
            self::Rejected => 'Rejected',
            self::Paid => 'Reimbursed',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Submitted => 'Awaiting VWSA review',
            self::UnderReview => 'Being reviewed by VWSA',
            self::InfoRequested => 'Additional information required',
            self::Approved => 'Approved, awaiting reimbursement',
            self::Rejected => 'Claim was not approved',
            self::Paid => 'Reimbursement paid',
        };
    }

    /**
     * Semantic colour key used by the status badge component.
     */
    public function tone(): string
    {
        return match ($this) {
            self::Submitted => 'blue',
            self::UnderReview => 'amber',
            self::InfoRequested => 'orange',
            self::Approved => 'emerald',
            self::Rejected => 'red',
            self::Paid => 'green',
        };
    }

    public function isPending(): bool
    {
        return in_array($this, [self::Submitted, self::UnderReview, self::InfoRequested], true);
    }

    public function isApproved(): bool
    {
        return in_array($this, [self::Approved, self::Paid], true);
    }

    public function canBeReviewed(): bool
    {
        return in_array($this, [self::Submitted, self::UnderReview, self::InfoRequested], true);
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $status) => [$status->value => $status->label()])
            ->all();
    }
}
