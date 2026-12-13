<?php

namespace App\Http\Middleware;

use App\Services\AutorisationsCommunaute;
use App\Support\Interactions\ContexteInteractions;
use App\Support\Tenancy\CommunauteCourante;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Garantit qu'aucune requête n'hérite de la communauté active ni du cache
 * d'autorisations d'une requête précédente (serveurs persistants, tests).
 */
class ReinitialiserContexteCommunaute
{
    public function __construct(
        private readonly CommunauteCourante $contexte,
        private readonly AutorisationsCommunaute $autorisations,
        private readonly ContexteInteractions $interactions,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->contexte->oublier();
        $this->autorisations->oublier();
        $this->interactions->oublier();

        return $next($request);
    }
}
