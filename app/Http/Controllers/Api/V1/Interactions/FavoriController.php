<?php

namespace App\Http\Controllers\Api\V1\Interactions;

use App\Enums\StatutCommunaute;
use App\Enums\StatutMembre;
use App\Enums\StatutPublication;
use App\Http\Controllers\Controller;
use App\Http\Resources\PublicationResource;
use App\Models\Communaute;
use App\Models\MembreCommunaute;
use App\Models\Publication;
use App\Models\User;
use App\Support\Interactions\ContexteInteractions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

/**
 * Favoris (donnée personnelle). La liste est refiltrée selon les droits
 * actuels : une publication d'une communauté quittée, fermée, ou une
 * publication masquée ou supprimée n'y apparaît plus.
 */
class FavoriController extends Controller
{
    public function __construct(private readonly ContexteInteractions $contexte) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var User $utilisateur */
        $utilisateur = $request->user();

        $mesCommunautes = MembreCommunaute::sansCloisonnement()->select('communaute_id')
            ->where('user_id', $utilisateur->id)->where('statut', StatutMembre::Actif)
            ->whereIn('communaute_id', Communaute::query()->select('id')->where('statut', StatutCommunaute::Active));

        $page = Publication::sansCloisonnement()
            ->join('favoris', 'favoris.publication_id', '=', 'publications.id')
            ->where('favoris.user_id', $utilisateur->id)
            ->where('publications.statut', StatutPublication::Publiee)
            ->where(fn (Builder $q) => $q->whereNull('publications.communaute_id')->orWhereIn('publications.communaute_id', $mesCommunautes))
            ->select('publications.*')
            ->with([...PublicationController::RELATIONS, 'communaute'])
            ->orderByDesc('favoris.created_at')
            ->paginate(20);

        $this->contexte->preparerPublications($page->getCollection(), $utilisateur);
        $ressources = PublicationResource::collection($page);
        $ressources->collection->each(fn (PublicationResource $r) => $r->avecActions = false);

        return $ressources;
    }

    public function ajouter(Request $request, Publication $publication): JsonResponse
    {
        $this->authorize('interagir', $publication);
        DB::table('favoris')->insertOrIgnore([
            'user_id' => $request->user()?->getAuthIdentifier(),
            'publication_id' => $publication->id,
            'created_at' => now(),
        ]);

        return response()->json(['data' => ['en_favori' => true]]);
    }

    public function retirer(Request $request, Publication $publication): JsonResponse
    {
        DB::table('favoris')
            ->where('user_id', $request->user()?->getAuthIdentifier())
            ->where('publication_id', $publication->id)
            ->delete();

        return response()->json(['data' => ['en_favori' => false]]);
    }
}
