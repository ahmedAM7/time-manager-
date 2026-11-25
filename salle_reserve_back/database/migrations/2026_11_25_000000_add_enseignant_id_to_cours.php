<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            // SQLite requires the reference inline when adding a column to an existing table.
            DB::statement('ALTER TABLE cours ADD COLUMN enseignant_id INTEGER REFERENCES enseignants(id) ON DELETE SET NULL');
            return;
        }
        Schema::table('cours', function (Blueprint $table) {
            $table->foreignId('enseignant_id')->nullable()->constrained('enseignants')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('cours', function (Blueprint $table) {
            if (DB::getDriverName() !== 'sqlite') {
                $table->dropForeign(['enseignant_id']);
            }
            $table->dropColumn('enseignant_id');
        });
    }
};
