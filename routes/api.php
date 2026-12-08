<?php

use App\Http\Controllers\Api\V1\Auth\UtilisateurConnecteController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Lectio — version 1 (préfixe /api/v1, voir bootstrap/app.php)
|--------------------------------------------------------------------------
|
| Les routes d'authentification (inscription, connexion, déconnexion,
| vérification d'e-mail, mot de passe oublié…) sont fournies par Fortify
| sous le préfixe /api/v1/auth (config/fortify.php).
|
*/

Route::middleware('auth:sanctum')->group(function () {
    Route::get('auth/user', UtilisateurConnecteController::class)->name('auth.user');
});
