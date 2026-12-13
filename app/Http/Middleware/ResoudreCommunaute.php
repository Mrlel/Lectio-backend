<?php

namespace App\Http\Middleware;

use App\Enums\StatutCommunaute;
use App\Enums\StatutMembre;
use App\Models\Communaute;
use App\Models\MembreCommunaute;
use App\Support\Tenancy\CommunauteCourante;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Détermine la communauté active à partir du slug de l'URL et vérifie que
 * l'utilisateur authentifié en est membre actif.
 *
 * - Le slug n'est qu'une demande : seule l'appartenance vérifiée en base ouvre l'accès.
 * - Non-membre, communauté suspendue, ou fermée (hors propriétaire) : 404, afin de
 *   ne jamais révéler l'existence d'une communauté privée.
 *
 * S'exécute avant SubstituteBindings (voir bootstrap/app.php) : les ressources
 * imbriquées sont donc résolues dans le contexte de la communauté.
 */
class ResoudreCommunaute
{
    public function __construct(private readonly CommunauteCourante $contexte) {}

    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        $parametre = $route?->parameter('communaute');
        $utilisateur = $request->user();

        if ($route === null || $utilisateur === null || $parametre === null) {
            throw new NotFoundHttpException;
        }

        $communaute = $parametre instanceof Communaute
            ? $parametre
            : Communaute::query()->where('slug', (string) $parametre)->first();

        if ($communaute === null || $communaute->statut === StatutCommunaute::Suspendue) {
            throw new NotFoundHttpException;
        }

        $membre = MembreCommunaute::sansCloisonnement()
            ->with('role')
            ->where('communaute_id', $communaute->id)
            ->where('user_id', $utilisateur->getAuthIdentifier())
            ->where('statut', StatutMembre::Actif)
            ->first();

        if ($membre === null) {
            throw new NotFoundHttpException;
        }

        if ($communaute->statut === StatutCommunaute::Fermee && ! $membre->estProprietaire()) {
            throw new NotFoundHttpException;
        }

        $this->contexte->definir($communaute, $membre);
        $route->setParameter('communaute', $communaute);

        return $next($request);
    }
}
