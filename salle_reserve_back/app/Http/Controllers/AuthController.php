<?php

namespace App\Http\Controllers;


use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\TransientToken;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'username' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        [$user, $token] = DB::transaction(function () use ($credentials) {
            $user = User::where('username', $credentials['username'])->lockForUpdate()->first();

            if (! $user || ! $user->login_enabled || ! Hash::check($credentials['password'], $user->password)) {
                throw ValidationException::withMessages([
                    'username' => ['The username or password is incorrect.'],
                ]);
            }

            return [$user, $user->createToken('time-manager')->plainTextToken];
        });

        return response()->json([
            'message' => 'Login successful',
            'user' => $user->makeVisible('must_change_password'),
            'token' => $token,
        ]);
    }

    public function logout(Request $request)
    {
        $token = $request->user()->currentAccessToken();

        if (! $token || $token instanceof TransientToken) {
            return response()->json(['message' => 'A bearer token is required.'], 403);
        }

        $token->delete();

        return response()->json([
            'message' => 'Logout successful',
        ]);
    }
}
