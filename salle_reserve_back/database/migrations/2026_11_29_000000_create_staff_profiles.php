<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        foreach (['admin' => 'administrateurs', 'responsable' => 'responsables_planning'] as $role => $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->foreignId('user_id')->primary()->constrained('users')->cascadeOnDelete();
                // Existing accounts have no recorded personal names.
                $table->string('nom', 100)->nullable();
                $table->string('prenom', 100)->nullable();
            });
            DB::table($name)->insertUsing(['user_id'], DB::table('users')->select('id')->where('role', $role));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('responsables_planning');
        Schema::dropIfExists('administrateurs');
    }
};
