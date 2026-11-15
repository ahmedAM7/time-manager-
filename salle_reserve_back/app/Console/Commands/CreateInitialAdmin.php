<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class CreateInitialAdmin extends Command
{
    protected $signature = 'user:create-initial-admin';

    protected $description = 'Interactively create the first administrator';

    public function handle()
    {
        if (User::where('role', 'admin')->exists()) {
            $this->error('An administrator already exists.');
            return self::FAILURE;
        }

        $username = $this->ask('Administrator username');
        $password = $this->secret('Administrator password (at least 8 characters)');
        $confirmation = $this->secret('Confirm password');
        $validator = Validator::make([
            'username' => $username,
            'password' => $password,
            'password_confirmation' => $confirmation,
        ], [
            'username' => ['required', 'string', 'max:255', 'unique:users,username'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }
            return self::FAILURE;
        }

        $user = new User();
        $user->username = $username;
        $user->password = Hash::make($password);
        $user->role = 'admin';
        $user->save();
        $this->info('Administrator created.');
        return self::SUCCESS;
    }
}
