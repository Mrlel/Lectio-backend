<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pour les contrôleurs partagés entre une communauté et l'espace public
 * (publications, commentaires…) : une fois la communauté résolue et les
 * liaisons imbriquées faites, le contexte vit dans CommunauteCourante ; on
 * retire le paramètre {communaute} pour que les méthodes reçoivent les mêmes
 * arguments dans les deux espaces. Placé après SubstituteBindings.
 */
class OublierParametreCommunaute
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->route()?->forgetParameter('communaute');

        return $next($request);
    }
}
