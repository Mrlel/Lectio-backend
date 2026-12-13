<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ConnexionRequest;
use App\Http\Resources\UtilisateurResource;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

/**
 * Connexion et déconnexion par session (cookies Sanctum de la SPA).
 *
 * Le nombre d'essais est limité par le limiteur « login » (voir AppServiceProvider).
 * La date de dernière connexion et le journal sont mis à jour par l'écouteur
 * de l'événement Login.
 */
class ConnexionController extends Controller
{
    public function store(ConnexionRequest $request): UtilisateurResource
    {
        $utilisateur = $request->authentifier();

        Auth::guard('web')->login($utilisateur, $request->boolean('remember'));
        // Nouvel identifiant de session : empêche la fixation de session.
        $request->session()->regenerate();

        return new UtilisateurResource($utilisateur->refresh());
    }

    public function destroy(Request $request): Response
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }
}
