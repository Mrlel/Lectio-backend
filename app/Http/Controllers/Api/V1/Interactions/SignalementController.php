<?php

namespace App\Http\Controllers\Api\V1\Interactions;

use App\Actions\Interactions\GererSignalements;
use App\Enums\StatutSignalement;
use App\Http\Controllers\Controller;
use App\Http\Requests\Interactions\ModerationRequest;
use App\Http\Requests\Interactions\SignalementRequest;
use App\Http\Resources\ProfilPublicResource;
use App\Models\Commentaire;
use App\Models\Publication;
use App\Models\Reaction;
use App\Models\Signalement;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Signaler un contenu (tout lecteur), puis traiter les signalements de la
 * communauté (`signalements.traiter`). L'identité des signaleurs n'est
 * jamais exposée, ni à l'auteur ni aux modérateurs.
 */
class SignalementController extends Controller
{
    private const MESSAGE = 'Merci : les modérateurs vont examiner ce contenu.';

    public function signalerPublication(SignalementRequest $request, Publication $publication, GererSignalements $signalements): JsonResponse
    {
        $this->authorize('signaler', $publication);
        $signalements->signaler($this->utilisateur($request), $publication, $request->motif(), $request->details());

        return response()->json(['message' => self::MESSAGE], 201);
    }

    public function signalerCommentaire(SignalementRequest $request, Commentaire $commentaire, GererSignalements $signalements): JsonResponse
    {
        $this->authorize('signaler', $commentaire);
        $signalements->signaler($this->utilisateur($request), $commentaire, $request->motif(), $request->details());

        return response()->json(['message' => self::MESSAGE], 201);
    }

    /** Contenus signalés en attente, un élément par contenu (les plus anciens d'abord). */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('traiterSignalements', Publication::class);

        /** @var Collection<string, Collection<int, Signalement>> $groupes */
        $groupes = Signalement::query()
            ->where('statut', StatutSignalement::EnAttente)
            ->oldest()
            ->limit(500)
            ->get()
            ->groupBy(fn (Signalement $s) => $s->cible_type.':'.$s->cible_id);

        $cibles = $this->cibles($groupes->flatten(1));

        $donnees = $groupes->map(function (Collection $liste, string $cle) use ($cibles) {
            /** @var Signalement $premier */
            $premier = $liste->first();
            $cible = $cibles[$cle] ?? null;

            return [
                'id' => $premier->id,
                'nombre' => $liste->count(),
                'premier_le' => $premier->created_at->toIso8601String(),
                'motifs' => $liste->map(fn (Signalement $s) => [
                    'motif' => $s->motif->value,
                    'libelle' => $s->motif->libelle(),
                    'details' => $s->details,
                    'le' => $s->created_at->toIso8601String(),
                ])->values(),
                'cible' => [
                    'type' => $premier->cible_type,
                    'id' => $premier->cible_id,
                    'existe' => $cible !== null,
                    'publication_id' => $cible instanceof Commentaire ? $cible->publication_id : $cible?->getKey(),
                    'extrait' => $cible === null ? null : Str::limit($cible->contenu, 280),
                    'statut' => $cible?->statut->value,
                    'auteur' => $cible?->auteur ? new ProfilPublicResource($cible->auteur) : null,
                ],
            ];
        })->values();

        return response()->json(['data' => $donnees, 'meta' => ['total' => $donnees->count()]]);
    }

    public function traiter(ModerationRequest $request, Signalement $signalement, GererSignalements $signalements): JsonResponse
    {
        $this->authorize('traiterSignalements', Publication::class);
        /** @var 'masquer'|'rejeter' $decision */
        $decision = $request->string('decision')->toString();

        $traite = $signalements->traiter($signalement, $this->utilisateur($request), $decision, $request->motif());

        return response()->json(['data' => ['id' => $traite->id, 'statut' => $traite->statut->value]]);
    }

    /**
     * @param  Collection<int, Signalement>  $signalements
     * @return array<string, Publication|Commentaire>
     */
    private function cibles(Collection $signalements): array
    {
        $ids = fn (string $type) => $signalements->where('cible_type', $type)->pluck('cible_id')->unique()->values();
        $resultat = [];

        foreach (Publication::query()->with('auteur')->whereIn('id', $ids(Reaction::PUBLICATION))->get() as $publication) {
            $resultat[Reaction::PUBLICATION.':'.$publication->id] = $publication;
        }
        foreach (Commentaire::query()->with('auteur')->whereIn('id', $ids(Reaction::COMMENTAIRE))->get() as $commentaire) {
            $resultat[Reaction::COMMENTAIRE.':'.$commentaire->id] = $commentaire;
        }

        return $resultat;
    }

    private function utilisateur(Request $request): User
    {
        /** @var User $utilisateur */
        $utilisateur = $request->user();

        return $utilisateur;
    }
}
