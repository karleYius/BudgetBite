<?php

namespace Tests;

use App\Http\Middleware\EnsureEligibleAccount;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    public function actingAs(Authenticatable $user, $guard = null)
    {
        if ($user instanceof User) {
            $this->withSession([EnsureEligibleAccount::SESSION_KEY => $user->sessionFingerprint()]);
        }

        return parent::actingAs($user, $guard);
    }
}
