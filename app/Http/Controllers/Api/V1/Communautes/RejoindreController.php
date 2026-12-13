<?php

namespace App\Http\Controllers\Api\V1\Communautes;

use App\Actions\Communautes\GererInvitations;
use App\Enums\StatutMembre;
use App\Http\Controllers\Controller;
use App\Http\Requests\Communautes\CodeInvitationRequest;
use App\Models\MembreCommunaute;
use Illuminate\Http\JsonResponse;

/**
 * Adhésion par lien ou code. Le code voyage dans le corps de la requête,
 * jamais dans l'URL (ni journaux serveur, ni en-tête Referer).
 */
class RejoindreController extends Controller
{
    /** Aperçu de la communauté avant de rejoindre (y compris privée : le code y donne droit). */
    public function apercu(CodeInvitationRequest $request, GererInvitations $invitations): JsonResponse
    {
        $communaute = $invitations->trouver($request->code())->communaute;

        return response()->json(['data' => [
            'slug' => $communaute->slug,
            'nom' => $communaute->nom,
            'description' => $communaute->description,
            'visibilite' => $communaute->visibilite->value,
            'nombre_membres' => $communaute->nombre_membres,
            'est_membre' => MembreCommunaute::sansCloisonnement()
                ->where('communaute_id', $communaute->id)
                ->where('user_id', $request->user()?->getAuthIdentifier())
                ->where('statut', StatutMembre::Actif)
                ->exists(),
        ]]);
    }

    public function rejoindre(CodeInvitationRequest $request, GererInvitations $invitations): JsonResponse
    {
        $communaute = $invitations->utiliser($request->user(), $request->code());

        return response()->json(['data' => ['slug' => $communaute->slug, 'nom' => $communaute->nom]]);
    }
}
