<?php

namespace App\Http\Controllers\Api\V1\Communautes;

use App\Actions\Communautes\GererDemandes;
use App\Enums\StatutDemande;
use App\Http\Controllers\Controller;
use App\Http\Requests\Communautes\DemandeAdhesionRequest;
use App\Http\Requests\Communautes\RefuserDemandeRequest;
use App\Http\Resources\DemandeAdhesionResource;
use App\Http\Resources\MembreCommunauteResource;
use App\Models\Communaute;
use App\Models\DemandeAdhesion;
use App\Support\Tenancy\CommunauteCourante;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Demandes d'adhésion : côté lecteur (envoyer, voir, annuler) et côté
 * communauté (liste, acceptation, refus).
 */
class DemandeAdhesionController extends Controller
{
    /** POST /communities/{slug}/join-requests : hors contexte de la communauté (pas encore membre). */
    public function store(DemandeAdhesionRequest $request, string $slug, GererDemandes $demandes): JsonResponse
    {
        $communaute = Communaute::query()->with('parametresDecouverte')->where('slug', $slug)->first()
            ?? throw new NotFoundHttpException;

        $demande = $demandes->demander($request->user(), $communaute, $request->validated('message'));

        return (new DemandeAdhesionResource($demande->setRelation('communaute', $communaute)))
            ->response()->setStatusCode(201);
    }

    /** Mes demandes en attente. */
    public function miennes(Request $request): AnonymousResourceCollection
    {
        $demandes = DemandeAdhesion::sansCloisonnement()
            ->with('communaute')
            ->where('user_id', $request->user()?->getAuthIdentifier())
            ->where('statut', StatutDemande::EnAttente)
            ->latest()
            ->get();

        return DemandeAdhesionResource::collection($demandes);
    }

    public function annuler(Request $request, string $demande, GererDemandes $demandes): JsonResponse
    {
        $modele = DemandeAdhesion::sansCloisonnement()->find($demande) ?? throw new NotFoundHttpException;
        $demandes->annuler($request->user(), $modele);

        return response()->json(null, 204);
    }

    public function index(Request $request, Communaute $communaute): AnonymousResourceCollection
    {
        $this->authorize('gererDemandes', $communaute);
        $validees = $request->validate(['statut' => ['nullable', 'in:en_attente,acceptee,refusee']]);

        $demandes = DemandeAdhesion::query()
            ->with('utilisateur')
            ->where('statut', $validees['statut'] ?? StatutDemande::EnAttente->value)
            ->oldest()
            ->paginate(30);

        return DemandeAdhesionResource::collection($demandes)->additional([
            'meta' => ['en_attente' => DemandeAdhesion::query()->where('statut', StatutDemande::EnAttente)->count()],
        ]);
    }

    public function accepter(Communaute $communaute, DemandeAdhesion $demande, GererDemandes $demandes): JsonResponse
    {
        $this->authorize('gererDemandes', $communaute);
        $acteur = app(CommunauteCourante::class)->membre() ?? abort(403);

        // 200 : la demande est traitée (l'adhésion créée en est la conséquence).
        return (new MembreCommunauteResource($demandes->accepter($acteur, $demande)->load(['utilisateur', 'role'])))
            ->response()->setStatusCode(200);
    }

    public function refuser(RefuserDemandeRequest $request, Communaute $communaute, DemandeAdhesion $demande, GererDemandes $demandes): DemandeAdhesionResource
    {
        $this->authorize('gererDemandes', $communaute);
        $acteur = app(CommunauteCourante::class)->membre() ?? abort(403);

        return new DemandeAdhesionResource($demandes->refuser($acteur, $demande, $request->validated('motif'))->load('utilisateur'));
    }
}
