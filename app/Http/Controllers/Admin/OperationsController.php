<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MenuAssistanceRequest;
use App\Models\Stall;
use App\Models\StallClosure;
use App\Models\User;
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
            'auditEnabled' => (bool) config('audit.enabled'),
            'feedback' => $request->session()->get('staff_feedback'),
            'summary' => [
                'Active stalls' => Stall::where('is_active', true)->count(),
                'Active vendors' => User::where('role', 'vendor')->whereNull('suspended_at')->count(),
                'Unresolved assistance requests' => MenuAssistanceRequest::where('status', '!=', 'resolved')->count(),
            ],
            'closures' => StallClosure::with('stall:id,name')->whereHas('stall', fn ($query) => $query->whereNull('deleted_at'))
                ->where('starts_at', '<=', now())->whereNull('reopened_at')
                ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
                ->latest('starts_at')->paginate(15, ['*'], 'closures'),
            'assistance' => MenuAssistanceRequest::with(['stall:id,name,deleted_at', 'vendor:id,name'])
                ->where('status', '!=', 'resolved')->oldest()->paginate(15, ['*'], 'assistance'),
        ]);
    }

    public function audit(): Response
    {
        abort_unless(config('audit.enabled'), 404);

        return Inertia::render('Admin/StallAudit', [
            'entries' => DB::table('stall_audit_entries as audit')
                ->join('users', 'users.id', '=', 'audit.administrator_id')
                ->join('stalls', 'stalls.id', '=', 'audit.stall_id')
                ->select('audit.*', 'users.name as administrator_name', 'stalls.name as stall_name')
                ->orderByDesc('audit.id')->paginate(25)->through(function (object $entry): object {
                    $entry->before_values = json_decode($entry->before_values ?? 'null', true, flags: JSON_THROW_ON_ERROR);
                    $entry->after_values = json_decode($entry->after_values ?? 'null', true, flags: JSON_THROW_ON_ERROR);

                    return $entry;
                }),
        ]);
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
