<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use App\Models\User;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('login_enabled')->default(true);
            $table->unsignedBigInteger('auth_version')->default(0);
        });

        // Existing inactive teacher profiles must not retain access after deployment.
        $inactiveAccounts = DB::table('enseignants')->where('actif', false)->whereNotNull('user_id')->select('user_id');
        $userIds = DB::table('users')->where('role', 'enseignant')->whereIn('id', $inactiveAccounts)->pluck('id');
        DB::table('users')->whereIn('id', $userIds)->update(['login_enabled' => false, 'auth_version' => 1]);
        DB::table('personal_access_tokens')->where('tokenable_type', User::class)->whereIn('tokenable_id', $userIds)->delete();
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['login_enabled', 'auth_version']);
        });
    }
};
