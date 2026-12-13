<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Middleware\RedirectIfAuthenticated;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Routes réservées aux visiteurs (inscription, connexion…). Un lecteur déjà
 * connecté qui les appelle depuis l'interface reçoit une réponse JSON
 * explicite (409, « deja_connecte ») plutôt qu'une redirection 302 que
 * l'interface ne peut pas interpréter.
 */
class VisiteurSeulement extends RedirectIfAuthenticated
{
    public function handle(Request $request, Closure $next, string ...$guards): Response
    {
        if ($request->expectsJson()) {
            foreach (empty($guards) ? [null] : $guards as $guard) {
                if (Auth::guard($guard)->check()) {
                    return response()->json([
                        'message' => 'Vous êtes déjà connecté.',
                        'code' => 'deja_connecte',
                    ], Response::HTTP_CONFLICT);
                }
            }
        }

        return parent::handle($request, $next, ...$guards);
    }
}
