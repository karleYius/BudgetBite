<?php

namespace App\Services;

use App\Models\Stall;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\Gate;

class StaffStall
{
    public function write(User $actor, Stall $stall, Closure $operation, string $ability = 'update'): mixed
    {
        Gate::forUser($actor)->authorize($ability, $stall);
        abort_if($actor->role === 'vendor' && ! $stall->is_active, 403);

        return $stall->getConnection()->transaction(function () use ($actor, $stall, $operation, $ability) {
            $actor = User::query()->lockForUpdate()->findOrFail($actor->id);
            $stall = Stall::query()->lockForUpdate()->findOrFail($stall->id);
            Gate::forUser($actor)->authorize($ability, $stall);
            abort_if($actor->role === 'vendor' && ! $stall->is_active, 403);

            return $operation($actor, $stall);
        }, attempts: 3);
    }
}
