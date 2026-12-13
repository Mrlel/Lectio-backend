<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ajoute les en-têtes HTTP de sécurité à toutes les réponses.
 *
 * L'API ne sert que du JSON : la politique CSP est donc maximale
 * (aucune ressource chargeable, aucun encadrement). La documentation
 * OpenAPI (Scramble, environnement local uniquement) est exclue de la CSP
 * car elle charge son interface depuis un CDN.
 */
class EnTetesSecurite
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $reponse */
        $reponse = $next($request);

        $entetes = $reponse->headers;

        $entetes->set('X-Content-Type-Options', 'nosniff');
        $entetes->set('X-Frame-Options', 'DENY');
        $entetes->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $entetes->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
        $entetes->set('Cross-Origin-Opener-Policy', 'same-origin');

        // La page de l'interface fixe sa propre politique (scripts et styles du domaine).
        if (! $request->is('docs/*') && ! $entetes->has('Content-Security-Policy')) {
            $entetes->set('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
        }

        if ($request->isSecure()) {
            $entetes->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        $entetes->remove('X-Powered-By');

        return $reponse;
    }
}
