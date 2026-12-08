<?php

use Illuminate\Support\Facades\Route;

/*
| Le backend Lectio est une API pure : l'interface est servie par la SPA React
| (dossier frontend/). Cette route se contente d'identifier le service.
*/
Route::get('/', fn () => response()->json([
    'application' => config('app.name'),
    'api' => url('/api/v1'),
]));
