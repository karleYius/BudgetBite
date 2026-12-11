<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function manageVendor(User $administrator, User $vendor): bool
    {
        return $administrator->isEligibleAdministrator() && $vendor->role === 'vendor' && ! $vendor->trashed();
    }
}
