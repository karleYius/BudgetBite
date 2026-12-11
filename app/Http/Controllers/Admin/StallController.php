<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FoodPriceAuthorization;
use App\Models\Stall;
use App\Models\StallVendorAssignment;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class StallController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('Admin/Stalls', [
            'stalls' => Stall::query()->with('currentVendorAssignment.vendor:id,name,suspended_at,deleted_at')
                ->orderBy('name')->orderBy('id')->paginate(15),
            'vendors' => User::query()->where('role', 'vendor')->whereNull('suspended_at')
                ->whereDoesntHave('stallAssignments', fn ($query) => $query->whereNull('ended_at'))
                ->orderBy('name')->get(['id', 'name', 'email']),
            'feedback' => $request->session()->get('stall_feedback'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Stall::create($request->validate(['name' => 'required|string|max:150', 'location' => 'required|string|max:255']));

        return back()->with('stall_feedback', 'Stall created.');
    }

    public function update(Request $request, Stall $stall): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'location' => 'required|string|max:255',
            'is_active' => 'required|boolean',
        ]);

        $this->withLockedStall($request, $stall, function (Stall $locked) use ($data): void {
            $locked->forceFill($data)->save();
            if ($locked->wasChanged('is_active') && ! $locked->is_active) {
                $this->revokePriceGrants($locked);
            }
        });

        return back()->with('stall_feedback', 'Stall updated.');
    }

    public function destroy(Request $request, Stall $stall): RedirectResponse
    {
        $this->withLockedStall($request, $stall, function (Stall $locked): void {
            if ($locked->currentVendorAssignment()->exists()) {
                throw ValidationException::withMessages(['stall' => 'End the current vendor assignment before deleting this stall.']);
            }

            $locked->delete();
        });

        return to_route('admin.stalls.index')->with('stall_feedback', 'Stall deleted.');
    }

    public function assign(Request $request, Stall $stall): RedirectResponse
    {
        $data = $request->validate(['vendor_id' => 'required|integer|min:1']);

        try {
            $this->withLockedStall($request, $stall, function (Stall $locked, User $administrator) use ($data): void {
                $vendor = User::query()->lockForUpdate()->find($data['vendor_id']);
                if ($vendor?->role !== 'vendor' || ! $vendor->canAuthenticate()) {
                    throw ValidationException::withMessages(['vendor_id' => 'Select an eligible vendor.']);
                }
                if (! $locked->is_active) {
                    throw ValidationException::withMessages(['vendor_id' => 'Activate this stall before assigning vendors.']);
                }
                if ($locked->currentVendorAssignment()->exists()) {
                    throw ValidationException::withMessages(['vendor_id' => 'This stall already has a vendor. End its current assignment first.']);
                }
                if ($vendor->stallAssignments()->whereNull('ended_at')->exists()) {
                    throw ValidationException::withMessages(['vendor_id' => 'This vendor already has a stall. End their current assignment first.']);
                }

                $assignment = new StallVendorAssignment;
                $assignment->vendor()->associate($vendor);
                $assignment->assignedBy()->associate($administrator);
                $assignment->assigned_at = now();
                $locked->vendorAssignments()->save($assignment);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['vendor_id' => 'The stall or vendor already has an active assignment. Refresh and try again.']);
        }

        return back()->with('stall_feedback', 'Vendor assigned.');
    }

    public function end(Request $request, Stall $stall, int $assignment): RedirectResponse
    {
        $this->withLockedStall($request, $stall, function (Stall $locked, User $administrator) use ($assignment): void {
            $record = $locked->vendorAssignments()->lockForUpdate()->findOrFail($assignment);
            if ($record->ended_at === null) {
                $record->endedBy()->associate($administrator);
                $record->ended_at = now();
                $record->save();
                $this->revokePriceGrants($locked);
            }
        });

        return back()->with('stall_feedback', 'Assignment ended.');
    }

    private function revokePriceGrants(Stall $stall): void
    {
        FoodPriceAuthorization::whereHas('foodListing', fn ($query) => $query->where('stall_id', $stall->id))
            ->whereNull('used_at')->whereNull('revoked_at')->where('expires_at', '>', now())
            ->update(['revoked_at' => now()]);
    }

    private function withLockedStall(Request $request, Stall $stall, callable $action): void
    {
        $stall->getConnection()->transaction(function () use ($request, $stall, $action): void {
            $administrator = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            $locked = Stall::query()->lockForUpdate()->findOrFail($stall->id);
            Gate::forUser($administrator)->authorize('manageAssignments', $locked);
            $action($locked, $administrator);
        }, attempts: 3);
    }
}
