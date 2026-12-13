<?php

namespace App\Http\Controllers\Api\V1\Interactions;

use App\Actions\Interactions\GererPublications;
use App\Enums\StatutPublication;
use App\Enums\TypePublication;
use App\Http\Controllers\Controller;
use App\Http\Requests\Interactions\ModerationRequest;
use App\Http\Requests\Interactions\PublicationRequest;
use App\Http\Resources\PublicationResource;
use App\Models\Publication;
use App\Models\User;
use App\Support\Interactions\ContexteInteractions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Publications de l'espace courant : la communauté de l'URL
 * (/communities/{c}/posts) ou l'espace public (/posts). Le cloisonnement
 * mixte borne chaque requête à cet espace ; {publication} d'un autre espace
 * donne 404.
 */
class PublicationController extends Controller
{
    public const RELATIONS = ['auteur', 'livre.auteurs', 'note', 'citation'];

    public function __construct(private readonly ContexteInteractions $contexte) {}

    /** Fil : épinglées d'abord, puis les plus récentes. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filtres = $request->validate([
            'type' => ['nullable', Rule::enum(TypePublication::class)],
            'statut' => ['nullable', 'in:en_attente,masquee'],
            'auteur' => ['nullable', 'in:moi'],
            'livre' => ['nullable', 'uuid'],
        ]);
        /** @var User $utilisateur */
        $utilisateur = $request->user();

        $requete = Publication::query()->with(self::RELATIONS);
        if (isset($filtres['statut'])) {
            $this->authorize('moderer', Publication::class);
            $requete->where('statut', $filtres['statut']);
        } else {
            // Ses propres publications en attente ou masquées restent visibles de l'auteur.
            $requete->where(fn (Builder $q) => $q->where('statut', StatutPublication::Publiee)->orWhere('user_id', $utilisateur->id))
                ->orderByDesc('epinglee');
        }

        $page = $requete
            ->when($filtres['type'] ?? null, fn (Builder $q, string $type) => $q->where('type', $type))
            ->when(isset($filtres['auteur']), fn (Builder $q) => $q->where('user_id', $utilisateur->id))
            ->when($filtres['livre'] ?? null, fn (Builder $q, string $livre) => $q->where('livre_id', $livre))
            ->latest()->orderByDesc('id')
            ->paginate(15)->withQueryString();

        $this->contexte->preparerPublications($page->getCollection(), $utilisateur);

        return PublicationResource::collection($page)->additional(['meta' => [
            'en_attente' => $request->user()?->can('moderer', Publication::class)
                ? Publication::query()->where('statut', StatutPublication::EnAttente)->count()
                : null,
        ]]);
    }

    public function store(PublicationRequest $request, GererPublications $publications): JsonResponse
    {
        $this->authorize('creer', Publication::class);
        /** @var User $utilisateur */
        $utilisateur = $request->user();
        /** @var array{type: string, contenu: string, livre_id?: string|null, note_lecture_id?: string|null, citation_id?: string|null, appreciation?: int|null} $donnees */
        $donnees = $request->validated();

        $publication = $publications->creer($utilisateur, $donnees);

        return $this->presenter($publication, $utilisateur)->response()->setStatusCode(201);
    }

    public function show(Request $request, Publication $publication): PublicationResource
    {
        $this->authorize('voir', $publication);

        return $this->presenter($publication, $request->user());
    }

    public function update(PublicationRequest $request, Publication $publication, GererPublications $publications): PublicationResource
    {
        $this->authorize('modifier', $publication);
        /** @var array{contenu?: string, appreciation?: int|null} $donnees */
        $donnees = $request->validated();

        return $this->presenter($publications->modifier($publication, $donnees), $request->user());
    }

    public function destroy(Request $request, Publication $publication, GererPublications $publications): Response
    {
        $this->authorize('supprimer', $publication);
        /** @var User $utilisateur */
        $utilisateur = $request->user();
        $publications->supprimer($publication, $utilisateur);

        return response()->noContent();
    }

    public function approuver(Request $request, Publication $publication, GererPublications $publications): PublicationResource
    {
        $this->authorize('moderer', Publication::class);

        return $this->presenter($publications->approuver($publication, $this->utilisateur($request)), $request->user());
    }

    public function masquer(ModerationRequest $request, Publication $publication, GererPublications $publications): PublicationResource
    {
        $this->authorize('moderer', Publication::class);

        return $this->presenter($publications->masquer($publication, $this->utilisateur($request), $request->motif()), $request->user());
    }

    public function retablir(Request $request, Publication $publication, GererPublications $publications): PublicationResource
    {
        $this->authorize('moderer', Publication::class);

        return $this->presenter($publications->retablir($publication, $this->utilisateur($request)), $request->user());
    }

    public function epingler(Request $request, Publication $publication, GererPublications $publications): PublicationResource
    {
        $this->authorize('epingler', Publication::class);

        return $this->presenter($publications->epingler($publication, $this->utilisateur($request), true), $request->user());
    }

    public function desepingler(Request $request, Publication $publication, GererPublications $publications): PublicationResource
    {
        $this->authorize('epingler', Publication::class);

        return $this->presenter($publications->epingler($publication, $this->utilisateur($request), false), $request->user());
    }

    private function presenter(Publication $publication, ?User $utilisateur): PublicationResource
    {
        $publication->load(self::RELATIONS);
        $this->contexte->preparerPublications([$publication], $utilisateur);

        return new PublicationResource($publication);
    }

    private function utilisateur(Request $request): User
    {
        /** @var User $utilisateur */
        $utilisateur = $request->user();

        return $utilisateur;
    }
}
