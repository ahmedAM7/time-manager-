
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reservations', function (Blueprint $table) {
            $table->id();

            // Foreign keys
            $table->foreignId('salle_id')
                  ->constrained('salles')
                  ->restrictOnDelete();

            $table->foreignId('cours_id')
                  ->constrained('cours')
                  ->restrictOnDelete();

            $table->foreignId('enseignant_id')
                  ->constrained('enseignants')
                  ->restrictOnDelete();

            $table->foreignId('user_id')
                  ->constrained('users')
                  ->restrictOnDelete();

            // Reservation schedule
            $table->date('date');
            $table->time('heure_debut');
            $table->time('heure_fin');

            // Reservation status
            $table->enum('statut', [
                'confirmee',
                'annulee'
            ])->default('confirmee');

            $table->timestamps();

            $table->index(['salle_id', 'date', 'statut']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reservations');
    }
};
