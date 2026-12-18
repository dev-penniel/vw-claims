<?php

namespace App\Policies;

use App\Enums\ClaimStatus;
use App\Models\Claim;
use App\Models\User;

class ClaimPolicy
{
    public function view(User $user, Claim $claim): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $user->dealership_id !== null && $claim->belongsToDealership($user->dealership_id);
    }

    public function create(User $user): bool
    {
        return $user->isDealership() && $user->dealership_id !== null;
    }

    public function review(User $user, Claim $claim): bool
    {
        return $user->isAdmin() && $claim->status->canBeReviewed();
    }

    public function comment(User $user, Claim $claim): bool
    {
        return $this->view($user, $claim);
    }

    public function resubmit(User $user, Claim $claim): bool
    {
        return ! $user->isAdmin()
            && $this->view($user, $claim)
            && $claim->canBeResubmitted();
    }

    public function markPaid(User $user, Claim $claim): bool
    {
        return $user->isAdmin() && $claim->status === ClaimStatus::Approved;
    }
}
