<?php

namespace App\Http\Controllers\Api\V1\Interactions;

use App\Actions\Interactions\GererCommentaires;
use App\Http\Controllers\Controller;
use App\Http\Requests\Interactions\CommentaireRequest;
use App\Http\Resources\CommentaireResource;
use App\Models\Commentaire;
use App\Models\Publication;
use App\Models\User;
use App\Support\Interactions\ContexteInteractions;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/** Commentaires d'une publication, avec un niveau de réponses. */
class CommentaireController extends Controller
{
    public function __construct(private readonly ContexteInteractions $contexte) {}

    public function index(Request $request, Publication $publication): AnonymousResourceCollection
    {
        $this->authorize('voir', $publication);

        $page = $publication->commentaires()
            ->whereNull('parent_id')
            ->with(['auteur', 'reponses' => fn (HasMany $q) => $q->with('auteur')->oldest()])
            ->oldest()->orderBy('id')
            ->paginate(30);

        $tous = $page->getCollection()->flatMap(fn (Commentaire $c) => [$c, ...$c->reponses]);
        $this->contexte->preparerCommentaires($tous, $request->user());

        return CommentaireResource::collection($page);
    }

    public function store(CommentaireRequest $request, Publication $publication, GererCommentaires $commentaires): JsonResponse
    {
        $this->authorize('interagir', $publication);
        /** @var User $utilisateur */
        $utilisateur = $request->user();

        $commentaire = $commentaires->ajouter(
            $publication,
            $utilisateur,
            $request->string('contenu')->toString(),
            $request->input('parent_id'),
        );

        return $this->presenter($commentaire, $utilisateur)->response()->setStatusCode(201);
    }

    public function update(CommentaireRequest $request, Commentaire $commentaire, GererCommentaires $commentaires): CommentaireResource
    {
        $this->authorize('modifier', $commentaire);

        return $this->presenter($commentaires->modifier($commentaire, $request->string('contenu')->toString()), $request->user());
    }

    public function destroy(Request $request, Commentaire $commentaire, GererCommentaires $commentaires): Response
    {
        $this->authorize('supprimer', $commentaire);
        /** @var User $utilisateur */
        $utilisateur = $request->user();
        $commentaires->supprimer($commentaire, $utilisateur);

        return response()->noContent();
    }

    public function masquer(Request $request, Commentaire $commentaire, GererCommentaires $commentaires): CommentaireResource
    {
        return $this->moderer($request, $commentaire, $commentaires, true);
    }

    public function retablir(Request $request, Commentaire $commentaire, GererCommentaires $commentaires): CommentaireResource
    {
        return $this->moderer($request, $commentaire, $commentaires, false);
    }

    private function moderer(Request $request, Commentaire $commentaire, GererCommentaires $commentaires, bool $masquer): CommentaireResource
    {
        $this->authorize('moderer', Commentaire::class);
        /** @var User $utilisateur */
        $utilisateur = $request->user();

        return $this->presenter($commentaires->masquer($commentaire, $utilisateur, $masquer), $utilisateur);
    }

    private function presenter(Commentaire $commentaire, ?User $utilisateur): CommentaireResource
    {
        $commentaire->load('auteur');
        $this->contexte->preparerCommentaires([$commentaire], $utilisateur);

        return new CommentaireResource($commentaire);
    }
}
