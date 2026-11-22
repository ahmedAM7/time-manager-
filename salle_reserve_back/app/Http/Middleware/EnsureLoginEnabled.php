<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\TransientToken;

class EnsureLoginEnabled
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        $sessionAuth = $user->currentAccessToken() instanceof TransientToken;
        $staleSession = $sessionAuth && $request->hasSession()
            && (int) $request->session()->get('auth_version', 0) !== $user->auth_version;

        if (! $user->login_enabled || $staleSession) {
            if ($sessionAuth && $request->hasSession()) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        return $next($request);
    }
}
