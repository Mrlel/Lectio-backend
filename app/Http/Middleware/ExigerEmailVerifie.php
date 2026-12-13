<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Exige une adresse e-mail vérifiée pour les opérations d'écriture.
 * La réponse porte un code exploitable par l'interface.
 */
class ExigerEmailVerifie
{
    public function handle(Request $request, Closure $next): Response
    {
        $utilisateur = $request->user();

        if ($utilisateur === null || ! $utilisateur->hasVerifiedEmail()) {
            return response()->json([
                'message' => 'Veuillez d’abord confirmer votre adresse e-mail.',
                'code' => 'email_non_verifie',
            ], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
