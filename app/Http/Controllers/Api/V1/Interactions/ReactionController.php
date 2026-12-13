<?php

namespace App\Http\Controllers\Api\V1\Interactions;

use App\Actions\Interactions\Reagir;
use App\Http\Controllers\Controller;
use App\Http\Requests\Interactions\ReactionRequest;
use App\Models\Commentaire;
use App\Models\Publication;
use App\Models\User;
use App\Support\Interactions\ContexteInteractions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Réagir à une publication ou à un commentaire ; renvoie les compteurs à jour. */
class ReactionController extends Controller
{
    public function __construct(private readonly ContexteInteractions $contexte) {}

    public function reagirPublication(ReactionRequest $request, Publication $publication, Reagir $reagir): JsonResponse
    {
        $this->authorize('interagir', $publication);
        $reagir->reagir($this->utilisateur($request), $publication, $request->type());

        return $this->compteurs($publication, $request);
    }

    public function retirerPublication(Request $request, Publication $publication, Reagir $reagir): JsonResponse
    {
        $this->authorize('interagir', $publication);
        $reagir->retirer($this->utilisateur($request), $publication);

        return $this->compteurs($publication, $request);
    }

    public function reagirCommentaire(ReactionRequest $request, Commentaire $commentaire, Reagir $reagir): JsonResponse
    {
        $this->authorize('interagir', $commentaire);
        $reagir->reagir($this->utilisateur($request), $commentaire, $request->type());

        return $this->compteurs($commentaire, $request);
    }

    public function retirerCommentaire(Request $request, Commentaire $commentaire, Reagir $reagir): JsonResponse
    {
        $this->authorize('interagir', $commentaire);
        $reagir->retirer($this->utilisateur($request), $commentaire);

        return $this->compteurs($commentaire, $request);
    }

    private function compteurs(Publication|Commentaire $cible, Request $request): JsonResponse
    {
        $cible instanceof Publication
            ? $this->contexte->preparerPublications([$cible], $request->user())
            : $this->contexte->preparerCommentaires([$cible], $request->user());

        return response()->json(['data' => $this->contexte->reactions($cible)]);
    }

    private function utilisateur(Request $request): User
    {
        /** @var User $utilisateur */
        $utilisateur = $request->user();

        return $utilisateur;
    }
}
