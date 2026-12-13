<?php

use App\Http\Controllers\InterfaceController;
use Illuminate\Support\Facades\Route;

/*
| L'API vit sous /api (routes/api.php). Toute autre adresse en GET renvoie
| l'interface React publiée dans public/ (voir InterfaceController) : les
| liens partagés et le rechargement d'une page fonctionnent en production.
*/
Route::get('/{chemin?}', InterfaceController::class)
    ->where('chemin', '^(?!api/|api$|sanctum/|storage/|docs|up$).*$')
    ->name('interface');
