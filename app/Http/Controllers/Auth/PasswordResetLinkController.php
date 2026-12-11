<?php

namespace App\Http\Controllers\Auth;

use App\Auth\PasswordLinkSender;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class PasswordResetLinkController extends Controller
{
    /**
     * Display the password reset link request view.
     */
    public function create(): Response
    {
        return Inertia::render('Auth/ForgotPassword', [
            'status' => session('status'),
        ]);
    }

    /**
     * Handle an incoming password reset link request.
     */
    public function store(Request $request, PasswordLinkSender $sender): RedirectResponse
    {
        $request->validate([
            'email' => 'required|email',
        ]);

        $sender->send(Str::lower(trim($request->input('email'))));

        return back()->with('status', 'If the account can receive a password link, check your email.');
    }
}
