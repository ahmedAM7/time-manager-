<?php

use App\Models\Cours;
use App\Models\Enseignant;
use App\Models\Reservation;
use App\Models\Salle;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\Process\Process;

if (getenv('APP_ENV') !== 'testing' || getenv('DB_CONNECTION') !== 'mysql'
    || getenv('DB_HOST') !== 'mysql_test' || getenv('DB_DATABASE') !== 'tm_concurrency'
    || getenv('DB_USERNAME') !== 'tm_test') {
    fwrite(STDERR, "Refusing to run outside the isolated concurrency database.\n");
    exit(1);
}

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (DB::connection()->getDriverName() !== 'mysql' || DB::connection()->getDatabaseName() !== 'tm_concurrency'
    || config('database.connections.mysql.host') !== 'mysql_test') {
    throw new RuntimeException('Unexpected database configuration; no migrations were run.');
}

Artisan::call('migrate', ['--force' => true]);

function createUser(string $name): User
{
    $user = new User();
    $user->username = $name;
    $user->password = Hash::make('isolated-test-password');
    $user->role = 'responsable';
    $user->save();
    return $user;
}

function runRace(string $label, array $first, array $second, string $expectedField, string $token1, string $token2): void
{
    $server = stream_socket_server('tcp://127.0.0.1:0', $errorNumber, $errorMessage);
    if (! $server) {
        throw new RuntimeException('Could not create test barrier: '.$errorMessage);
    }
    $address = 'tcp://'.stream_socket_get_name($server, false);
    $workers = [
        new Process([PHP_BINARY, __DIR__.'/worker.php', $address, $token1, json_encode($first, JSON_THROW_ON_ERROR)]),
        new Process([PHP_BINARY, __DIR__.'/worker.php', $address, $token2, json_encode($second, JSON_THROW_ON_ERROR)]),
    ];
    $clients = [];

    try {
        foreach ($workers as $worker) {
            $worker->setTimeout(30);
            $worker->start();
        }
        foreach ($workers as $worker) {
            $client = stream_socket_accept($server, 20);
            if (! $client || fgets($client) !== "READY\n") {
                throw new RuntimeException('A worker did not reach the test barrier.');
            }
            $clients[] = $client;
        }
        // Both independent Laravel processes are ready before either request is dispatched.
        foreach ($clients as $client) {
            fwrite($client, 'G');
            fclose($client);
        }
        $clients = [];
        $results = [];
        foreach ($workers as $worker) {
            $worker->wait();
            if (! $worker->isSuccessful()) {
                throw new RuntimeException('Worker failed: '.$worker->getErrorOutput());
            }
            $results[] = json_decode($worker->getOutput(), true, 512, JSON_THROW_ON_ERROR);
        }

        $statuses = array_column($results, 'status');
        sort($statuses);
        if ($statuses !== [201, 422]) {
            throw new RuntimeException($label.' expected one 201 and one 422: '.json_encode($results));
        }
        $rejected = $results[$results[0]['status'] === 422 ? 0 : 1];
        if (! isset($rejected['body']['errors'][$expectedField])) {
            throw new RuntimeException($label.' rejected the wrong field: '.json_encode($rejected));
        }
        if (Reservation::where('date', $first['date'])->where('statut', 'confirmee')->count() !== 1) {
            throw new RuntimeException($label.' did not leave exactly one confirmed reservation.');
        }
        echo $label.": passed (one booking accepted, one conflicting request rejected)\n";
    } finally {
        foreach ($clients as $client) {
            fclose($client);
        }
        fclose($server);
        foreach ($workers as $worker) {
            if ($worker->isRunning()) {
                $worker->stop(1);
            }
        }
    }
}

$user1 = createUser('race_user_1');
$user2 = createUser('race_user_2');
$token1 = $user1->createToken('race')->plainTextToken;
$token2 = $user2->createToken('race')->plainTextToken;
$teacher1 = Enseignant::create(['nom' => 'Test', 'prenom' => 'One', 'email' => 'one@example.test']);
$teacher2 = Enseignant::create(['nom' => 'Test', 'prenom' => 'Two', 'email' => 'two@example.test']);
$room1 = Salle::create(['nom' => 'Test A', 'capacite' => 20, 'localisation' => 'Test', 'statut' => 'disponible']);
$room2 = Salle::create(['nom' => 'Test B', 'capacite' => 20, 'localisation' => 'Test', 'statut' => 'disponible']);
$course1 = Cours::create(['nom' => 'Course one']);
$course2 = Cours::create(['nom' => 'Course two']);
$date = CarbonImmutable::now('Africa/Casablanca')->addDays(10)->format('Y-m-d');
$base = ['date' => $date, 'heure_debut' => '09:00', 'heure_fin' => '10:00'];

runRace('Same room, different teachers', $base + [
    'salle_id' => $room1->id, 'enseignant_id' => $teacher1->id, 'cours_id' => $course1->id,
], $base + [
    'salle_id' => $room1->id, 'enseignant_id' => $teacher2->id, 'cours_id' => $course2->id,
], 'salle_id', $token1, $token2);

$base['date'] = CarbonImmutable::now('Africa/Casablanca')->addDays(11)->format('Y-m-d');
runRace('Same teacher, different rooms', $base + [
    'salle_id' => $room1->id, 'enseignant_id' => $teacher1->id, 'cours_id' => $course1->id,
], $base + [
    'salle_id' => $room2->id, 'enseignant_id' => $teacher1->id, 'cours_id' => $course2->id,
], 'enseignant_id', $token1, $token2);
