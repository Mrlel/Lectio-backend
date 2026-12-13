<?php

use App\Http\Controllers\Api\V1\Auth\ConnexionController;
use App\Http\Controllers\Api\V1\Auth\InscriptionController;
use App\Http\Controllers\Api\V1\Auth\MotDePasseController;
use App\Http\Controllers\Api\V1\Auth\MotDePasseOublieController;
use App\Http\Controllers\Api\V1\Auth\VerificationEmailController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Authentification — préfixe /api/v1/auth (voir bootstrap/app.php)
|--------------------------------------------------------------------------
|
| Chargées dans le groupe « web » (session + protection CSRF) : la SPA
| s'authentifie par cookie de session, après GET /sanctum/csrf-cookie.
| Chaque route est limitée par le limiteur « authentification »
| (voir AppServiceProvider), la connexion en plus par le limiteur « login ».
|
*/

// --- Visiteurs uniquement -----------------------------------------------------
Route::middleware('guest:web')->group(function () {
    Route::post('register', InscriptionController::class)->name('register.store');
    Route::post('login', [ConnexionController::class, 'store'])->middleware('throttle:login')->name('login.store');
    Route::post('forgot-password', [MotDePasseOublieController::class, 'envoyerLien'])->name('password.email');
    Route::post('reset-password', [MotDePasseOublieController::class, 'reinitialiser'])->name('password.update');
});

// --- Utilisateurs connectés ---------------------------------------------------
Route::middleware('auth:web')->group(function () {
    // La déconnexion reste possible pour un compte suspendu.
    Route::post('logout', [ConnexionController::class, 'destroy'])->name('logout');

    Route::middleware('compte.actif')->group(function () {
        Route::get('email/verify/{id}/{hash}', [VerificationEmailController::class, 'verifier'])
            ->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
        Route::post('email/verification-notification', [VerificationEmailController::class, 'renvoyer'])
            ->middleware('throttle:6,1')->name('verification.send');

        Route::put('user/password', [MotDePasseController::class, 'update'])->name('user-password.update');
    });
});
