<?php

namespace App\Services;

use App\Models\Stall;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\Gate;

class StaffStall
{
    public function write(User $actor, Stall $stall, Closure $operation): mixed
    {
        Gate::forUser($actor)->authorize('update', $stall);
        abort_if($actor->role === 'vendor' && ! $stall->is_active, 403);

        return $stall->getConnection()->transaction(function () use ($actor, $stall, $operation) {
            $actor = User::query()->lockForUpdate()->findOrFail($actor->id);
            $stall = Stall::query()->lockForUpdate()->findOrFail($stall->id);
            Gate::forUser($actor)->authorize('update', $stall);
            abort_if($actor->role === 'vendor' && ! $stall->is_active, 403);

            return $operation($actor, $stall);
        }, attempts: 3);
    }
}
