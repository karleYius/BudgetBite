<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureEligibleAccount
{
    public const SESSION_KEY = 'account_session_fingerprint';

    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('web');
        $user = $guard->user();

        if ($user === null) {
            return $next($request);
        }

        $fingerprint = $request->session()->get(self::SESSION_KEY);

        if ($user->canAuthenticate() && ($guard->viaRemember()
            || (is_string($fingerprint) && hash_equals($user->sessionFingerprint(), $fingerprint)))) {
            if ($guard->viaRemember()) {
                $request->session()->put(self::SESSION_KEY, $user->sessionFingerprint());
            }

            return $next($request);
        }

        $guard->logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $request->expectsJson()
            ? response()->json(['message' => 'Unauthenticated.'], 401)
            : to_route('login');
    }
}
