<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\SessionAuthController;
use App\Http\Controllers\Api\ReservationController;
use App\Http\Controllers\Api\SalleController;
use App\Http\Controllers\Api\EnseignantController;
use App\Http\Controllers\Api\CoursController;
use App\Http\Controllers\Api\TimetableController;
use App\Http\Controllers\Api\StaffAccountController;
use App\Http\Controllers\PasswordController;
// Authentication
Route::post('/login', [AuthController::class, 'login'])
    ->middleware('throttle:login');
Route::post('/session/login', [SessionAuthController::class, 'login'])
    ->middleware('throttle:login');
Route::post('/session/logout', [SessionAuthController::class, 'logout'])
    ->middleware('auth:web');

// Protected routes
Route::middleware(['auth:sanctum', 'login.enabled', 'password.changed'])->group(function () {

    // Current authenticated user
    Route::get('/user', fn (Request $request) => $request->user()->makeVisible('must_change_password'));
    Route::post('/password', [PasswordController::class, 'update'])->middleware('throttle:login');

    // Logout
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::middleware('role:admin')->prefix('comptes/{role}')
        ->where(['role' => 'admin|responsable', 'id' => '[0-9]+'])->group(function () {
            Route::get('/', [StaffAccountController::class, 'index']);
            Route::post('/', [StaffAccountController::class, 'store']);
            Route::put('/{id}', [StaffAccountController::class, 'update']);
            Route::delete('/{id}', [StaffAccountController::class, 'destroy']);
        });



Route::get('/salles', [SalleController::class, 'index']);

Route::post('/salles', [SalleController::class, 'store']);
Route::put('/salles/{salle}', [SalleController::class, 'update']);
Route::delete('/salles/{salle}', [SalleController::class, 'destroy']);
Route::get('/enseignants', [EnseignantController::class, 'index']);
Route::get('/mon-profil-enseignant', [EnseignantController::class, 'myProfile']);
Route::post('/enseignants', [EnseignantController::class, 'store']);
Route::post('/enseignants/{enseignant}/account', [EnseignantController::class, 'createAccount']);
Route::put('/enseignants/{enseignant}', [EnseignantController::class, 'update']);
Route::delete('/enseignants/{enseignant}', [EnseignantController::class, 'destroy']);
Route::get('/cours', [CoursController::class, 'index']);
Route::post('/cours', [CoursController::class, 'store']);
Route::put('/cours/{cours}', [CoursController::class, 'update']);
Route::delete('/cours/{cours}', [CoursController::class, 'destroy']);
    // Role-based dashboards
    foreach (['admin', 'responsable', 'enseignant'] as $role) {
        Route::get('/dashboard/'.$role, fn () => response()->json(['role' => $role]))
            ->middleware('role:'.$role);
    }

Route::get('/reservations', [ReservationController::class, 'index']);
Route::get('/mes-reservations', [ReservationController::class, 'mine']);
Route::get('/timetable', [TimetableController::class, 'index']);
    Route::middleware('role:responsable,enseignant')->group(function () {
        Route::post('/reservations', [ReservationController::class, 'store']);
        Route::put('/reservations/{reservation}', [ReservationController::class, 'update']);
        Route::patch('/reservations/{reservation}/cancel', [ReservationController::class, 'cancel']);
    });
});
