<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bloque immédiatement un compte suspendu, y compris s'il possède encore une
 * session ouverte : la session est détruite et la requête refusée (403).
 */
class VerifierCompteActif
{
    public function handle(Request $request, Closure $next): Response
    {
        $utilisateur = $request->user();

        if ($utilisateur !== null && $utilisateur->estSuspendu()) {
            Auth::guard('web')->logout();

            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            return response()->json([
                'message' => 'Votre compte est suspendu. Contactez l’équipe Lectorum pour plus d’informations.',
                'code' => 'compte_suspendu',
            ], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
