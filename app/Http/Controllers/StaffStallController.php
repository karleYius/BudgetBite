<?php

namespace App\Http\Controllers;

use App\Models\FoodCategory;
use App\Models\FoodListing;
use App\Models\Stall;
use App\Models\StallClosure;
use App\Models\User;
use App\Services\FoodImages;
use App\Services\StaffStall;
use App\Services\StallAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class StaffStallController extends Controller
{
    public function __construct(private StaffStall $staff, private FoodImages $images) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAssigned', Stall::class);
        $stall = $request->user()->assignedStalls()->where('stalls.is_active', true)->orderBy('stalls.id')->first();

        return $stall ? $this->page($request, $stall) : Inertia::render('Vendor/Stalls', [
            'stall' => null,
            'feedback' => $request->session()->get('staff_feedback'),
        ]);
    }

    public function showAssigned(Request $request, Stall $stall): Response
    {
        Gate::authorize('view', $stall);

        return $this->page($request, $stall);
    }

    public function hours(Request $request, Stall $stall): RedirectResponse
    {
        abort_unless($request->user()->isEligibleAdministrator(), 403);
        $data = $request->validate([
            'hours' => ['present', 'array', 'max:56'],
            'hours.*.iso_day_of_week' => ['required', 'integer', 'between:1,7'],
            'hours.*.opens_at' => ['required', 'date_format:H:i'],
            'hours.*.closes_at' => ['required', 'regex:/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$|^24:00$/D'],
        ]);
        $hours = collect($data['hours'])->sortBy('opens_at')->groupBy('iso_day_of_week');
        foreach ($hours as $windows) {
            $previousClose = null;
            foreach ($windows as $window) {
                if ($window['opens_at'] >= $window['closes_at'] || ($previousClose && $window['opens_at'] < $previousClose)) {
                    throw ValidationException::withMessages(['hours' => 'Opening must precede closing, and windows cannot overlap.']);
                }
                $previousClose = $window['closes_at'];
            }
        }
        $this->staff->write($request->user(), $stall, function (User $admin, Stall $stall) use ($data) {
            abort_unless($admin->isEligibleAdministrator(), 403);
            $audit = StallAudit::enabledFor($admin);
            $before = $audit ? StallAudit::hours($stall) : null;
            $stall->operatingHours()->delete();
            $stall->operatingHours()->createMany($data['hours']);
            if ($audit) {
                StallAudit::record($admin, $stall, 'stall_schedule', $stall->id, 'Operating hours updated', $before, StallAudit::hours($stall));
            }
        });

        return back()->with('staff_feedback', 'Operating hours saved.');
    }

    public function show(Request $request, Stall $stall): Response
    {
        Gate::authorize('update', $stall);

        return $this->page($request, $stall);
    }

    private function page(Request $request, Stall $stall): Response
    {
        $now = now();
        $admin = $request->user()->isEligibleAdministrator();
        $listings = fn () => $stall->foodListings()->withTrashed()->orderBy('name')->orderBy('id')->paginate(20)
            ->through(function (FoodListing $listing) use ($now, $request, $admin) {
                $data = $listing->only(['id', 'name', 'description', 'price', 'food_category_id', 'availability_status']);
                $data['image_url'] = $this->images->url($listing->image_object_key);
                $data['archived'] = $listing->trashed() || ! $listing->is_active || ($listing->ends_at !== null && $listing->ends_at <= $now);
                $data['publication'] = $listing->starts_at?->setTimezone('Asia/Manila')->toDateString();
                $data['can_copy'] = $listing->listing_type === 'permanent' || $listing->ends_at <= $now;
                $data['authorized_price'] = $admin && ! $data['archived']
                    ? $listing->priceAuthorizations()->where('administrator_user_id', $request->user()->id)
                        ->where('expected_price', $listing->price)->whereNull('used_at')->whereNull('revoked_at')
                        ->where('expires_at', '>', $now)->latest('id')->value('authorized_price')
                    : null;

                return $data;
            });

        $closing = $this->activeClosures($stall, $now)->latest('id')->first();

        return Inertia::render('Vendor/Stalls', [
            'stall' => $stall->only(['id', 'name', 'location', 'is_active']),
            'canDeleteStall' => $admin && ! $stall->currentVendorAssignment()->exists(),
            'closures' => $closing?->only(['id', 'reason']),
            'hours' => $stall->operatingHours()->orderBy('iso_day_of_week')->orderBy('opens_at')
                ->get(['iso_day_of_week', 'opens_at', 'closes_at']),
            'categories' => FoodCategory::where('is_active', true)->whereIn('slug', ['meals', 'snacks', 'drinks'])
                ->orderBy('name')->get(['id', 'name']),
            'administrators' => $admin ? [] : User::query()->where('role', 'administrator')
                ->whereNull('suspended_at')->orderBy('name')->get(['id', 'name']),
            'listings' => $listings,
            'feedback' => $request->session()->get('staff_feedback'),
        ]);
    }

    public function close(Request $request, Stall $stall): RedirectResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $this->staff->write($request->user(), $stall, function (User $actor, Stall $stall) use ($data) {
            abort_unless($stall->is_active, 409, 'Activate the stall first.');
            $now = now();
            if ($this->activeClosures($stall, $now)->exists()) {
                return;
            }
            $closure = new StallClosure(['starts_at' => $now, 'reason' => $data['reason'] ?? null]);
            $closure->creator()->associate($actor);
            $stall->closures()->save($closure);
            StallAudit::record($actor, $stall, 'stall_closure', $closure->id, 'Stall temporarily closed', null, $closure->only(['starts_at', 'ends_at', 'reopened_at']));
        });

        return back()->with('staff_feedback', 'Temporary closure recorded.');
    }

    public function reopen(Request $request, Stall $stall): RedirectResponse
    {
        $this->staff->write($request->user(), $stall, function (User $actor, Stall $stall) {
            $now = now();
            $closures = $this->activeClosures($stall, $now)->lockForUpdate()->get();
            foreach ($closures as $closure) {
                $fields = ['starts_at', 'ends_at', 'reopened_at'];
                $before = $closure->only($fields);
                if ($now->format($closure->getDateFormat()) === $closure->starts_at->format($closure->getDateFormat())) {
                    throw ValidationException::withMessages(['reason' => 'Try reopening again in a moment.']);
                }
                $closure->reopenedBy()->associate($actor);
                $closure->reopened_at = $now;
                $closure->save();
                StallAudit::record($actor, $stall, 'stall_closure', $closure->id, 'Stall reopened', $before, $closure->only($fields));
            }
        });

        return back()->with('staff_feedback', 'Temporary closure ended. Regular hours apply.');
    }

    public function assistance(Request $request, Stall $stall): RedirectResponse
    {
        abort_unless($request->user()->role === 'vendor', 403);
        $data = $request->validate(['details' => ['required', 'string', 'max:4000']]);
        $this->staff->write($request->user(), $stall, function (User $vendor, Stall $stall) use ($data) {
            abort_unless($vendor->role === 'vendor', 403);
            $record = $stall->menuAssistanceRequests()->make($data);
            $record->vendor()->associate($vendor);
            $record->save();
        });

        return back()->with('staff_feedback', 'Assistance requested.');
    }

    private function activeClosures(Stall $stall, $now)
    {
        return $stall->closures()->whereNull('reopened_at')->where('starts_at', '<=', $now)
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', $now));
    }
}
