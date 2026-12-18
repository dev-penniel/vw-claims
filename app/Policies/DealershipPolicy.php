<?php

namespace App\Policies;

use App\Models\Dealership;
use App\Models\User;

class DealershipPolicy
{
    public function view(User $user, Dealership $dealership): bool
    {
        return $user->isAdmin() || $user->dealership_id === $dealership->id;
    }

    public function manage(User $user): bool
    {
        return $user->isAdmin();
    }
}
