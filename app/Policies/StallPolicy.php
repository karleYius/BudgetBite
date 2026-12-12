<?php

namespace App\Policies;

use App\Models\Stall;
use App\Models\User;

class StallPolicy
{
    public function viewAssigned(User $user): bool
    {
        return $user->role === 'vendor' && $user->canAuthenticate();
    }

    public function view(User $user, Stall $stall): bool
    {
        return $this->viewAssigned($user) && ! $stall->trashed() && $stall->is_active
            && $user->assignedStalls()->whereKey($stall->getKey())->exists();
    }

    public function update(User $user, Stall $stall): bool
    {
        if ($stall->trashed()) {
            return false;
        }

        return $this->manageAssignments($user, $stall)
            || ($user->role === 'vendor' && $user->canAuthenticate()
                && $user->assignedStalls()->whereKey($stall->getKey())->exists());
    }

    public function manageAssignments(User $user, Stall $stall): bool
    {
        return $user->isEligibleAdministrator() && ! $stall->trashed();
    }

    public function manageListings(User $user, Stall $stall): bool
    {
        return $this->view($user, $stall);
    }
}
