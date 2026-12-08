<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Resources\UtilisateurResource;
use Illuminate\Http\Request;

/**
 * Renvoie l'utilisateur authentifié (utilisé par la SPA au chargement).
 */
class UtilisateurConnecteController extends Controller
{
    public function __invoke(Request $request): UtilisateurResource
    {
        return new UtilisateurResource($request->user());
    }
}
