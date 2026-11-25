<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\TransientToken;

class PasswordController extends Controller
{
    public function update(Request $request)
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'max:255', 'confirmed', 'different:current_password'],
        ]);
        DB::transaction(function () use ($request, $data) {
            $user = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            if (! $user->login_enabled || ! Hash::check($data['current_password'], $user->password)) {
                throw ValidationException::withMessages(['current_password' => 'Le mot de passe actuel est incorrect.']);
            }
            $user->password = Hash::make($data['password']);
            $user->must_change_password = false;
            $user->auth_version++;
            $user->tokens()->delete();
            $user->save();
            if ($request->user()->currentAccessToken() instanceof TransientToken && $request->hasSession()) {
                $request->session()->regenerate();
                $request->session()->put('auth_version', $user->auth_version);
            }
        });

        return response()->json(['message' => 'Mot de passe modifié avec succès.']);
    }
}
