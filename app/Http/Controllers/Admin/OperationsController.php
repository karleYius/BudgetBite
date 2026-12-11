<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MenuAssistanceRequest;
use App\Models\Stall;
use App\Models\StallClosure;
use App\Models\StallRegistrationRequest;
use App\Models\StallVendorAssignment;
use App\Models\User;
use App\Models\VendorRegistrationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class OperationsController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('Admin/Operations', [
            'feedback' => $request->session()->get('staff_feedback'),
            'summary' => [
                'Active stalls' => Stall::where('is_active', true)->count(),
                'Active vendors' => User::where('role', 'vendor')->whereNull('suspended_at')->count(),
                'Pending vendor applications' => VendorRegistrationRequest::where('status', 'pending')->count(),
                'Pending stall applications' => StallRegistrationRequest::where('status', 'pending')->count(),
                'Unresolved assistance requests' => MenuAssistanceRequest::where('status', '!=', 'resolved')->count(),
            ],
            'closures' => StallClosure::with('stall:id,name')->whereHas('stall', fn ($query) => $query->whereNull('deleted_at'))
                ->where('starts_at', '<=', now())->whereNull('reopened_at')
                ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
                ->latest('starts_at')->paginate(15, ['*'], 'closures'),
            'applications' => StallRegistrationRequest::with('vendor:id,name')->where('status', 'pending')
                ->oldest()->paginate(15, ['*'], 'applications'),
            'assistance' => MenuAssistanceRequest::with(['stall:id,name,deleted_at', 'vendor:id,name'])
                ->where('status', '!=', 'resolved')->oldest()->paginate(15, ['*'], 'assistance'),
        ]);
    }

    public function apply(Request $request): RedirectResponse
    {
        abort_unless($request->user()->role === 'vendor', 403);
        $data = $request->validate([
            'requested_name' => ['required', 'string', 'max:150'],
            'requested_location' => ['required', 'string', 'max:255'],
            'details' => ['nullable', 'string', 'max:4000'],
        ]);
        DB::transaction(function () use ($request, $data) {
            $vendor = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($vendor->role === 'vendor' && $vendor->canAuthenticate(), 403);
            if ($vendor->stallAssignments()->whereNull('ended_at')->exists()
                || StallRegistrationRequest::where('vendor_user_id', $vendor->id)->where('status', 'pending')->exists()) {
                throw ValidationException::withMessages(['requested_name' => 'You already have a stall assignment or a pending application.']);
            }
            $application = new StallRegistrationRequest($data);
            $application->vendor()->associate($vendor);
            $application->save();
        }, attempts: 3);

        return back()->with('staff_feedback', 'Stall application submitted.');
    }

    public function review(Request $request, StallRegistrationRequest $application): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'decision_note' => ['nullable', 'string', 'max:2000'],
        ]);
        DB::transaction(function () use ($request, $application, $data) {
            $admin = $this->administrator($request);
            $vendor = User::withTrashed()->lockForUpdate()->findOrFail($application->vendor_user_id);
            $record = StallRegistrationRequest::query()->lockForUpdate()->findOrFail($application->id);
            if ($record->status !== 'pending') {
                throw ValidationException::withMessages(['decision' => 'This application has already been reviewed.']);
            }
            $now = now();
            if ($data['decision'] === 'approved') {
                if ($vendor->role !== 'vendor' || ! $vendor->canAuthenticate() || $vendor->stallAssignments()->whereNull('ended_at')->exists()) {
                    throw ValidationException::withMessages(['decision' => 'The vendor must be active and unassigned.']);
                }
                $stall = Stall::create(['name' => $record->requested_name, 'location' => $record->requested_location]);
                $assignment = new StallVendorAssignment;
                $assignment->vendor()->associate($vendor);
                $assignment->assignedBy()->associate($admin);
                $assignment->assigned_at = $now;
                $stall->vendorAssignments()->save($assignment);
                $record->approvedStall()->associate($stall);
            }
            $record->reviewer()->associate($admin);
            $record->status = $data['decision'];
            $record->reviewed_at = $now;
            $record->decision_note = $data['decision_note'] ?? null;
            $record->save();
        }, attempts: 3);

        return back()->with('staff_feedback', 'Stall application reviewed.');
    }

    public function assistance(Request $request, MenuAssistanceRequest $assistance): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['in_progress', 'resolved'])],
            'resolution_note' => ['nullable', 'string', 'max:4000'],
        ]);
        DB::transaction(function () use ($request, $assistance, $data) {
            $admin = $this->administrator($request);
            $record = MenuAssistanceRequest::query()->lockForUpdate()->findOrFail($assistance->id);
            if ($record->status === 'resolved') {
                throw ValidationException::withMessages(['status' => 'This request is already resolved.']);
            }
            $record->handler()->associate($admin);
            $record->status = $data['status'];
            $record->resolved_at = $record->status === 'resolved' ? now() : null;
            $record->resolution_note = $data['resolution_note'] ?? null;
            $record->save();
        }, attempts: 3);

        return back()->with('staff_feedback', 'Assistance request updated.');
    }

    private function administrator(Request $request): User
    {
        $admin = User::query()->lockForUpdate()->findOrFail($request->user()->id);
        abort_unless($admin->isEligibleAdministrator(), 403);

        return $admin;
    }
}
