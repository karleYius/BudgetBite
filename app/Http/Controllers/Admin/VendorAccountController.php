<?php

namespace App\Http\Controllers\Admin;

use App\Auth\PasswordLinkSender;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class VendorAccountController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('Admin/Vendors', [
            'vendors' => User::query()->where('role', 'vendor')->orderBy('name')->orderBy('id')
                ->paginate(20, ['id', 'name', 'email', 'email_verified_at', 'suspended_at']),
            'feedback' => $request->session()->get('vendor_review_feedback'),
        ]);
    }

    public function store(Request $request, PasswordLinkSender $sender): RedirectResponse
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower(trim($request->input('email')))]);
        }

        $attributes = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')],
            'role' => 'missing',
        ]);

        try {
            $vendor = (new User)->getConnection()->transaction(function () use ($request, $attributes): User {
                $administrator = User::query()->lockForUpdate()->findOrFail($request->user()->id);
                abort_unless($administrator->isEligibleAdministrator(), 403);

                $vendor = new User($attributes + ['password' => Str::random(48)]);
                $vendor->role = 'vendor';
                $vendor->save();

                return $vendor;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'An account already uses this email.']);
        }

        $sent = $sender->send($vendor->email, $vendor->id) === Password::RESET_LINK_SENT;

        return to_route('admin.vendors.index')->with('vendor_review_feedback', $sent
            ? 'Vendor created. Password setup link sent.'
            : 'Vendor created. The setup link could not be sent. You can resend it from this page.');
    }

    public function resend(User $vendor, PasswordLinkSender $sender): RedirectResponse
    {
        Gate::authorize('manageVendor', $vendor);
        abort_unless($vendor->canAuthenticate() && $vendor->email_verified_at === null, 422);

        return back()->with('vendor_review_feedback', match ($sender->send($vendor->email, $vendor->id)) {
            Password::RESET_LINK_SENT => 'Password setup link sent.',
            Password::RESET_THROTTLED => 'A setup link was requested recently. Wait before trying again.',
            default => 'The setup link could not be sent.',
        });
    }

    public function suspend(Request $request, User $vendor): RedirectResponse
    {
        return $this->setSuspension($request, $vendor, suspend: true);
    }

    public function reactivate(Request $request, User $vendor): RedirectResponse
    {
        return $this->setSuspension($request, $vendor, suspend: false);
    }

    private function setSuspension(Request $request, User $vendor, bool $suspend): RedirectResponse
    {
        Gate::authorize('manageVendor', $vendor);

        $vendor->getConnection()->transaction(function () use ($request, $vendor, $suspend): void {
            $administrator = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            $vendor = User::query()->lockForUpdate()->findOrFail($vendor->getKey());

            Gate::forUser($administrator)->authorize('manageVendor', $vendor);

            if (($vendor->suspended_at !== null) === $suspend) {
                return;
            }

            $vendor->suspended_at = $suspend ? now() : null;

            if ($suspend) {
                $vendor->setRememberToken(Str::random(60));
                Password::broker()->deleteToken($vendor);
                $vendor->grantedFoodPriceAuthorizations()
                    ->whereNull('used_at')
                    ->whereNull('revoked_at')
                    ->where('expires_at', '>', now())
                    ->update(['revoked_at' => now()]);
            }

            $vendor->save();
        }, attempts: 3);

        return back()->with('vendor_review_feedback', $suspend ? 'Vendor account suspended.' : 'Vendor account reactivated.');
    }
}
