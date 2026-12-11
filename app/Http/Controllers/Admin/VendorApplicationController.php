<?php

namespace App\Http\Controllers\Admin;

use App\Auth\PasswordLinkSender;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\VendorRegistrationRequest;
use App\Rules\GmailAddress;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class VendorApplicationController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'status' => ['sometimes', Rule::in(['pending', 'approved', 'rejected'])],
        ]);
        $status = $filters['status'] ?? 'pending';

        $applications = VendorRegistrationRequest::query()
            ->where('status', $status)
            ->with('approvedVendor:id,email,role,email_verified_at,suspended_at,deleted_at')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->appends(['status' => $status])
            ->through(fn (VendorRegistrationRequest $application): array => [
                ...Arr::only($application->toArray(), ['id', 'name', 'email', 'details', 'status', 'created_at']),
                'can_resend' => $this->canResend($application),
            ]);

        return Inertia::render('Admin/VendorApplications', [
            'applications' => $applications,
            'status' => $status,
            'feedback' => $request->session()->get('vendor_review_feedback'),
        ]);
    }

    public function approve(Request $request, VendorRegistrationRequest $application, PasswordLinkSender $sender): RedirectResponse
    {
        $vendor = $this->decide($request, $application, approve: true);
        $sender->deferVendorSetup($vendor);

        return $this->redirectToReview('approved',
            'Application approved. Password setup email requested. Use Resend setup link if it does not arrive.');
    }

    public function reject(Request $request, VendorRegistrationRequest $application): RedirectResponse
    {
        $this->decide($request, $application, approve: false);

        return $this->redirectToReview('rejected', 'Application rejected.');
    }

    public function resend(Request $request, VendorRegistrationRequest $application, PasswordLinkSender $sender): RedirectResponse
    {
        $this->validateAction($request);

        if (! $this->canResend($application)) {
            throw ValidationException::withMessages(['application' => 'This application is not eligible for a setup link.']);
        }

        $delivery = $sender->send($application->email, $application->approved_vendor_user_id);

        return $this->redirectToReview('approved', match ($delivery) {
            Password::RESET_LINK_SENT => 'Password setup link sent.',
            Password::RESET_THROTTLED => 'A setup link was requested recently. Wait before trying again.',
            default => 'The setup link was not sent. Check email delivery configuration and try again.',
        });
    }

    private function decide(Request $request, VendorRegistrationRequest $application, bool $approve): ?User
    {
        $this->validateAction($request);
        $administratorId = $request->user()->getKey();
        $connection = $application->getConnection();

        try {
            return $connection->transaction(function () use ($application, $administratorId, $approve): ?User {
                $application = VendorRegistrationRequest::query()
                    ->lockForUpdate()
                    ->findOrFail($application->getKey());

                if ($application->status !== 'pending') {
                    throw ValidationException::withMessages(['application' => 'This application has already been reviewed.']);
                }

                $vendor = null;

                if ($approve) {
                    Validator::make(['application' => $application->email], [
                        'application' => ['bail', 'required', 'email', 'max:255', new GmailAddress],
                    ], ['application.email' => 'This application needs a valid Gmail address before it can be approved.'])->validate();

                    if (User::withTrashed()->where('email', $application->email)->exists()) {
                        throw $this->accountConflict();
                    }

                    $vendor = new User([
                        'name' => $application->name,
                        'email' => $application->email,
                        'password' => Str::random(48),
                    ]);
                    $vendor->role = 'vendor';
                    $vendor->save();
                    $application->approvedVendor()->associate($vendor);
                }

                $application->status = $approve ? 'approved' : 'rejected';
                $application->reviewed_by_user_id = $administratorId;
                $application->reviewed_at = now();
                $application->save();

                return $vendor;
            }, attempts: 3);
        } catch (UniqueConstraintViolationException $exception) {
            if ($approve && User::withTrashed()->where('email', $application->email)->exists()) {
                throw $this->accountConflict();
            }

            throw $exception;
        }
    }

    private function canResend(VendorRegistrationRequest $application): bool
    {
        $vendor = $application->status === 'approved' ? $application->approvedVendor : null;

        return $vendor?->role === 'vendor' && $vendor->email === $application->email
            && $vendor->email_verified_at === null && $vendor->suspended_at === null && ! $vendor->trashed();
    }

    private function validateAction(Request $request): void
    {
        $request->validate([
            'role' => 'missing',
            'status' => 'missing',
            'administrator_id' => 'missing',
            'administrator_user_id' => 'missing',
            'reviewed_by' => 'missing',
            'reviewed_by_user_id' => 'missing',
            'approved_user_id' => 'missing',
            'approved_vendor_user_id' => 'missing',
            'reviewed_at' => 'missing',
            'decision_timestamp' => 'missing',
        ]);
    }

    private function accountConflict(): ValidationException
    {
        return ValidationException::withMessages([
            'application' => 'An account already uses this email. Review the account manually before taking further action.',
        ]);
    }

    private function redirectToReview(string $status, string $feedback): RedirectResponse
    {
        return to_route('admin.vendor-applications.index', ['status' => $status])
            ->with('vendor_review_feedback', $feedback);
    }
}
