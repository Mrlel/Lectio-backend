<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Protège l'espace d'administration globale : réservé au super administrateur.
 * Un propriétaire ou administrateur de communauté n'y a pas accès.
 */
class ExigerSuperAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        Gate::authorize('administrer-plateforme');

        return $next($request);
    }
}
