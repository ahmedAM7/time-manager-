<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SessionAuthController extends Controller
{
    public function login(Request $request)
    {
        // Sanctum starts a session only for a configured first-party frontend.
        abort_unless($request->hasSession(), 400, 'A first-party session is required.');

        $credentials = $request->validate([
            'username' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::guard('web')->attempt($credentials)) {
            throw ValidationException::withMessages([
                'username' => ['The username or password is incorrect.'],
            ]);
        }

        $user = DB::transaction(function () use ($request) {
            $user = User::whereKey(Auth::guard('web')->id())->lockForUpdate()->firstOrFail();
            if (! $user->login_enabled) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
                throw ValidationException::withMessages([
                    'username' => ['The username or password is incorrect.'],
                ]);
            }

            $request->session()->regenerate();
            $request->session()->put('auth_version', $user->auth_version);
            return $user;
        });

        return response()->json(['message' => 'Login successful', 'user' => $user->makeVisible('must_change_password')]);
    }

    public function logout(Request $request)
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }
}
