
<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\Api\ReservationController;

// Authentication
Route::post('/login', [AuthController::class, 'login'])
    ->middleware('throttle:login');

// Protected routes
Route::middleware('auth:sanctum')->group(function () {

    // Current authenticated user
    Route::get('/user', fn (Request $request) => $request->user());

    // Logout
    Route::post('/logout', [AuthController::class, 'logout']);

    // Role-based dashboards
    foreach (['admin', 'responsable', 'enseignant'] as $role) {
        Route::get('/dashboard/'.$role, fn () => response()->json(['role' => $role]))
            ->middleware('role:'.$role);
    }

Route::get('/reservations', [ReservationController::class, 'index']);
    // Create a reservation
    Route::post('/reservations', [
        ReservationController::class,
        'store'
    ]);
    
Route::put('/reservations/{reservation}', [ReservationController::class, 'update']);
Route::patch('/reservations/{reservation}/cancel', [ReservationController::class, 'cancel']);
});
