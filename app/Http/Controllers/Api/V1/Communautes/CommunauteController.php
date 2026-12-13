<?php

namespace App\Http\Controllers\Api\V1\Communautes;

use App\Actions\Communautes\ChangerStatutCommunaute;
use App\Actions\Communautes\CreerCommunaute;
use App\Enums\StatutDemande;
use App\Enums\StatutMembre;
use App\Enums\VisibiliteCommunaute;
use App\Http\Controllers\Controller;
use App\Http\Requests\Communautes\ConfirmerParMotDePasseRequest;
use App\Http\Requests\Communautes\CreerCommunauteRequest;
use App\Http\Requests\Communautes\ImageCommunauteRequest;
use App\Http\Requests\Communautes\ModifierCommunauteRequest;
use App\Http\Resources\CommunautePubliqueResource;
use App\Http\Resources\CommunauteResource;
use App\Http\Resources\MesCommunautesResource;
use App\Models\Communaute;
use App\Models\MembreCommunaute;
use App\Models\User;
use App\Services\Journaliseur;
use App\Services\TraitementImage;
use App\Support\Tenancy\CommunauteCourante;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class CommunauteController extends Controller
{
    /**
     * Découverte : mode d'adhésion, demande en attente et adhésion de
     * l'utilisateur, chargés en une requête chacun (pas de N+1).
     *
     * @param  Builder<Communaute>  $requete
     */
    private function avecAdhesion(Builder $requete, string $utilisateurId): void
    {
        $requete->with([
            'parametresDecouverte',
            'demandesAdhesion' => fn ($sous) => $sous->where('user_id', $utilisateurId)->where('statut', StatutDemande::EnAttente),
        ])->addSelect(['communautes.*', 'est_membre' => MembreCommunaute::sansCloisonnement()
            ->selectRaw('1')
            ->whereColumn('membres_communaute.communaute_id', 'communautes.id')
            ->where('membres_communaute.user_id', $utilisateurId)
            ->where('membres_communaute.statut', StatutMembre::Actif)
            ->limit(1),
        ]);
    }

    /** Découverte des communautés publiques actives (recherche facultative). */
    public function index(Request $request): AnonymousResourceCollection
    {
        $validees = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $communautes = Communaute::query()
            ->decouvrables()
            ->tap(fn ($requete) => $this->avecAdhesion($requete, (string) $request->user()?->getAuthIdentifier()))
            ->when($validees['q'] ?? null, function ($requete, string $recherche) {
                $motif = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $recherche).'%';
                $requete->where(fn ($sous) => $sous->where('nom', 'like', $motif)->orWhere('description', 'like', $motif));
            })
            ->orderByDesc('nombre_membres')
            ->orderBy('nom')
            ->paginate($validees['per_page'] ?? 20);

        return CommunautePubliqueResource::collection($communautes);
    }

    /** Communautés dont l'utilisateur est membre actif. */
    public function mesCommunautes(Request $request): AnonymousResourceCollection
    {
        /** @var User $utilisateur */
        $utilisateur = $request->user();

        $communautes = $utilisateur->communautes()
            ->where('communautes.statut', '!=', 'suspendue')
            ->orderBy('communautes.nom')
            ->get();

        return MesCommunautesResource::collection($communautes);
    }

    public function store(CreerCommunauteRequest $request, CreerCommunaute $action): JsonResponse
    {
        /** @var User $utilisateur */
        $utilisateur = $request->user();
        /** @var array{nom: string, description?: string|null, visibilite: string, mode_adhesion?: string|null} $donnees */
        $donnees = $request->validated();

        $communaute = $action->executer($utilisateur, $donnees);

        $membre = MembreCommunaute::sansCloisonnement()->with('role')
            ->where('communaute_id', $communaute->id)->where('user_id', $utilisateur->id)->firstOrFail();

        return (new CommunauteResource($communaute->refresh(), $membre))->response()->setStatusCode(201);
    }

    /**
     * Fiche d'une communauté : complète pour un membre actif, réduite pour une
     * communauté publique, 404 dans tous les autres cas (communauté privée).
     */
    public function show(Request $request, string $slug): JsonResource
    {
        $communaute = Communaute::query()->where('slug', $slug)->where('statut', '!=', 'suspendue')->first()
            ?? throw new NotFoundHttpException;

        $membre = MembreCommunaute::sansCloisonnement()->with('role')
            ->where('communaute_id', $communaute->id)
            ->where('user_id', $request->user()?->getAuthIdentifier())
            ->where('statut', StatutMembre::Actif)
            ->first();

        if ($membre !== null && ($communaute->estActive() || $membre->estProprietaire())) {
            return new CommunauteResource($communaute, $membre);
        }

        if ($communaute->visibilite === VisibiliteCommunaute::Publique && $communaute->estActive()) {
            $communaute->load([
                'parametresDecouverte',
                'demandesAdhesion' => fn ($requete) => $requete
                    ->where('user_id', $request->user()?->getAuthIdentifier())
                    ->where('statut', StatutDemande::EnAttente),
            ]);

            return new CommunautePubliqueResource($communaute);
        }

        throw new NotFoundHttpException;
    }

    public function update(ModifierCommunauteRequest $request, Communaute $communaute, Journaliseur $journal): CommunauteResource
    {
        $this->authorize('modifier', $communaute);

        $communaute->fill($request->validated());
        $champs = array_keys($communaute->getDirty());
        $communaute->save();

        $journal->enregistrer('communaute.modifiee', $communaute, ['champs' => implode(',', $champs)], $communaute->id);

        return new CommunauteResource($communaute, app(CommunauteCourante::class)->membre());
    }

    /** Image de la communauté (carrée, ré-encodée) ; l'ancienne est effacée. */
    public function enregistrerImage(ImageCommunauteRequest $request, Communaute $communaute, TraitementImage $images, Journaliseur $journal): CommunauteResource
    {
        $this->authorize('modifier', $communaute);

        $ancienne = $communaute->image_chemin;
        /** @var UploadedFile $fichier */
        $fichier = $request->file('image');
        $communaute->forceFill(['image_chemin' => $images->enregistrerImageCommunaute($fichier)])->save();
        $images->supprimer($ancienne);
        $journal->enregistrer('communaute.modifiee', $communaute, ['champs' => 'image'], $communaute->id);

        return new CommunauteResource($communaute, app(CommunauteCourante::class)->membre());
    }

    public function supprimerImage(Communaute $communaute, TraitementImage $images, Journaliseur $journal): CommunauteResource
    {
        $this->authorize('modifier', $communaute);

        $images->supprimer($communaute->image_chemin);
        $communaute->forceFill(['image_chemin' => null])->save();
        $journal->enregistrer('communaute.modifiee', $communaute, ['champs' => 'image'], $communaute->id);

        return new CommunauteResource($communaute, app(CommunauteCourante::class)->membre());
    }

    public function fermer(Communaute $communaute, ChangerStatutCommunaute $action): CommunauteResource
    {
        $this->authorize('administrer', $communaute);

        return new CommunauteResource($action->fermer($communaute), app(CommunauteCourante::class)->membre());
    }

    public function rouvrir(Communaute $communaute, ChangerStatutCommunaute $action): CommunauteResource
    {
        $this->authorize('administrer', $communaute);

        return new CommunauteResource($action->rouvrir($communaute), app(CommunauteCourante::class)->membre());
    }

    /** Suppression (logique) définitive pour les membres : confirmation par mot de passe. */
    public function destroy(ConfirmerParMotDePasseRequest $request, Communaute $communaute, Journaliseur $journal): JsonResponse
    {
        $this->authorize('administrer', $communaute);

        DB::transaction(function () use ($communaute, $journal) {
            $journal->enregistrer('communaute.supprimee', $communaute, [], $communaute->id);
            $communaute->delete();
        });

        return response()->json(null, 204);
    }
}
