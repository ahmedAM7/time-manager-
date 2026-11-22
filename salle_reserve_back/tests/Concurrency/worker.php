<?php

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

if (getenv('APP_ENV') !== 'testing' || getenv('DB_CONNECTION') !== 'mysql'
    || getenv('DB_HOST') !== 'mysql_test' || getenv('DB_DATABASE') !== 'tm_concurrency'
    || getenv('DB_USERNAME') !== 'tm_test') {
    fwrite(STDERR, "Refusing to run outside the isolated concurrency database.\n");
    exit(1);
}

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

$socket = stream_socket_client($argv[1], $errorNumber, $errorMessage, 20);
if (! $socket) {
    throw new RuntimeException('Could not connect to the test barrier: '.$errorMessage);
}
stream_set_timeout($socket, 30);
fwrite($socket, "READY\n");
if (fread($socket, 1) !== 'G') {
    throw new RuntimeException('The test barrier did not release the worker.');
}
fclose($socket);

$request = Request::create('/api/reservations', 'POST', [], [], [], [
    'HTTP_ACCEPT' => 'application/json',
    'CONTENT_TYPE' => 'application/json',
    'HTTP_AUTHORIZATION' => 'Bearer '.$argv[2],
], $argv[3]);
$response = $kernel->handle($request);
echo json_encode([
    'status' => $response->getStatusCode(),
    'body' => json_decode($response->getContent(), true),
], JSON_THROW_ON_ERROR);
$kernel->terminate($request, $response);
