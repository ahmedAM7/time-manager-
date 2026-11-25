<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class RequirePasswordChange
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->user()->must_change_password && ! $request->is('api/user', 'api/password', 'api/logout')) {
            return response()->json(['message' => 'Vous devez changer votre mot de passe avant de continuer.', 'password_change_required' => true], 403);
        }

        return $next($request);
    }
}
