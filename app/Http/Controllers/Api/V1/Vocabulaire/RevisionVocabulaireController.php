<?php

namespace App\Http\Controllers\Api\V1\Vocabulaire;

use App\Enums\StatutMot;
use App\Enums\TypeExercice;
use App\Http\Controllers\Controller;
use App\Http\Requests\Vocabulaire\RevisionRequest;
use App\Http\Resources\MotVocabulaireResource;
use App\Models\MotVocabulaire;
use App\Models\RevisionVocabulaire;
use App\Models\User;
use App\Services\Vocabulaire\ExercicesVocabulaire;
use App\Services\Vocabulaire\RevisionEspacee;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Révision du vocabulaire : mots à revoir et leurs exercices, correction et
 * planification (répétition espacée), historique.
 */
class RevisionVocabulaireController extends Controller
{
    public function __construct(
        private readonly ExercicesVocabulaire $exercices,
        private readonly RevisionEspacee $repetition,
    ) {}

    /** Prochains exercices ; `type` absent ou « melange » : un type au hasard par mot. */
    public function prochains(Request $request): JsonResponse
    {
        $filtres = $request->validate([
            'type' => ['nullable', Rule::in([...array_column(TypeExercice::cases(), 'value'), 'melange'])],
            'limite' => ['nullable', 'integer', 'between:1,30'],
        ]);
        $utilisateur = $this->utilisateur($request);
        $type = TypeExercice::tryFrom($filtres['type'] ?? 'melange');

        return response()->json([
            'data' => $this->exercices->prochains($utilisateur, $type, $filtres['limite'] ?? 10),
            'meta' => ['a_revoir' => $utilisateur->mots()->aRevoir()->count()],
        ]);
    }

    public function store(RevisionRequest $request): JsonResponse
    {
        $utilisateur = $this->utilisateur($request);
        $donnees = $request->validated();
        $type = TypeExercice::from($donnees['type_exercice']);

        [$mot, $resultat] = DB::transaction(function () use ($utilisateur, $donnees, $type) {
            /** @var MotVocabulaire $mot */
            $mot = $utilisateur->mots()->lockForUpdate()->findOrFail($donnees['mot_vocabulaire_id']);
            $qualite = $this->exercices->qualite($mot, $type, $donnees['reponse'] ?? null, $donnees['qualite'] ?? null);
            $maintenant = now();
            $resultat = $this->repetition->appliquer($mot, $qualite, $maintenant) + ['qualite' => $qualite];
            $mot->save();

            $revision = new RevisionVocabulaire([
                'type_exercice' => $type,
                'qualite' => $qualite,
                'reussie' => $resultat['reussie'],
                'niveau_avant' => $resultat['niveau_avant'],
                'niveau_apres' => $resultat['niveau_apres'],
                'revisee_le' => $maintenant,
            ]);
            $revision->forceFill(['user_id' => $utilisateur->id, 'mot_vocabulaire_id' => $mot->id])->save();

            return [$mot, $resultat];
        });

        return response()->json(['data' => [
            'reussie' => $resultat['reussie'],
            'qualite' => $resultat['qualite'],
            'niveau_avant' => $resultat['niveau_avant'],
            'niveau_apres' => $resultat['niveau_apres'],
            'bonne_reponse' => ['mot' => $mot->mot, 'definition' => $mot->definition, 'exemple' => $mot->exemple],
            'mot' => new MotVocabulaireResource($mot->load('livre')),
        ]], 201);
    }

    /** Historique des révisions et mots appris (maîtrisés). */
    public function historique(Request $request): JsonResponse
    {
        $filtres = $request->validate(['per_page' => ['nullable', 'integer', 'between:1,100']]);
        $utilisateur = $this->utilisateur($request);

        $revisions = $utilisateur->revisionsVocabulaire()->with('mot')
            ->orderByDesc('revisee_le')->paginate($filtres['per_page'] ?? 30);
        $semaine = $utilisateur->revisionsVocabulaire()->where('revisee_le', '>=', now()->subDays(7));
        $appris = $utilisateur->mots()->with('livre')->where('statut', StatutMot::Maitrise)
            ->orderByDesc('maitrise_le')->limit(10)->get();

        return response()->json([
            'data' => $revisions->getCollection()->map(fn (RevisionVocabulaire $revision) => [
                'id' => $revision->id,
                'type_exercice' => $revision->type_exercice->value,
                'qualite' => $revision->qualite,
                'reussie' => $revision->reussie,
                'niveau_avant' => $revision->niveau_avant,
                'niveau_apres' => $revision->niveau_apres,
                'revisee_le' => $revision->revisee_le->toIso8601String(),
                'mot' => $revision->mot === null ? null : [
                    'id' => $revision->mot->id,
                    'mot' => $revision->mot->mot,
                    'supprime' => $revision->mot->trashed(),
                ],
            ])->values(),
            'meta' => [
                'current_page' => $revisions->currentPage(),
                'last_page' => $revisions->lastPage(),
                'per_page' => $revisions->perPage(),
                'total' => $revisions->total(),
            ],
            'resume' => [
                'revisions_7_jours' => (clone $semaine)->count(),
                'reussies_7_jours' => (clone $semaine)->where('reussie', true)->count(),
                'mots_maitrises' => $utilisateur->mots()->where('statut', StatutMot::Maitrise)->count(),
                'appris_recemment' => MotVocabulaireResource::collection($appris),
            ],
        ]);
    }

    private function utilisateur(Request $request): User
    {
        /** @var User $utilisateur */
        $utilisateur = $request->user();

        return $utilisateur;
    }
}
