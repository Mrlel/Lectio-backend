<?php

namespace App\Http\Controllers\Api\V1\Communautes;

use App\Actions\Communautes\QuitterCommunaute;
use App\Actions\Communautes\TransfererPropriete;
use App\Http\Controllers\Controller;
use App\Http\Requests\Communautes\TransfererProprieteRequest;
use App\Http\Resources\CommunauteResource;
use App\Models\Communaute;
use App\Models\MembreCommunaute;
use App\Support\Tenancy\CommunauteCourante;
use Illuminate\Http\JsonResponse;

/**
 * Adhésion de l'utilisateur courant : quitter la communauté, transférer la propriété.
 */
class AdhesionController extends Controller
{
    public function quitter(Communaute $communaute, CommunauteCourante $contexte, QuitterCommunaute $action): JsonResponse
    {
        $action->executer($contexte->membre() ?? abort(404));

        return response()->json(null, 204);
    }

    public function transfererPropriete(TransfererProprieteRequest $request, Communaute $communaute, CommunauteCourante $contexte, TransfererPropriete $action): CommunauteResource
    {
        $this->authorize('administrer', $communaute);

        $proprietaire = $contexte->membre() ?? abort(403);

        // Recherche cloisonnée : un membre d'une autre communauté est introuvable.
        $nouveau = MembreCommunaute::query()->with('role')->findOrFail($request->validated('membre_id'));

        $action->executer($communaute, $proprietaire, $nouveau);

        return new CommunauteResource($communaute->refresh(), $proprietaire->refresh()->load('role'));
    }
}
