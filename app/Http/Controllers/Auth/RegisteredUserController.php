<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\VendorRegistrationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class RegisteredUserController extends Controller
{
    public function create(Request $request): Response
    {
        return Inertia::render('Auth/Register', [
            'applicationSubmitted' => $request->session()->get('vendor_application_submitted', false),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $email = $request->input('email');

        if (is_string($email)) {
            $request->merge(['email' => Str::lower(trim($email))]);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255',
            'details' => 'nullable|string|max:2000',
        ]);

        $application = new VendorRegistrationRequest($validated);
        $application->updateTimestamps();
        $attributes = $application->getAttributes();

        // Target the partial unique index so only duplicate pending requests are ignored.
        $application->getConnection()->insert(<<<'SQL'
            INSERT INTO vendor_registration_requests (name, email, details, created_at, updated_at)
            SELECT ?, ?, ?, ?, ?
            WHERE NOT EXISTS (SELECT 1 FROM users WHERE email = ?)
            ON CONFLICT (email) WHERE status = 'pending' DO NOTHING
            SQL, [
            $attributes['name'],
            $attributes['email'],
            $attributes['details'] ?? null,
            $attributes['created_at'],
            $attributes['updated_at'],
            $attributes['email'],
        ]);

        return to_route('register')->with('vendor_application_submitted', true);
    }
}
