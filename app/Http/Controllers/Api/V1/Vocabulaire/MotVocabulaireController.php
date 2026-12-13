<?php

namespace App\Http\Controllers\Api\V1\Vocabulaire;

use App\Enums\StatutMot;
use App\Http\Controllers\Controller;
use App\Http\Requests\Vocabulaire\MotVocabulaireRequest;
use App\Http\Resources\MotVocabulaireResource;
use App\Models\MotVocabulaire;
use App\Models\SeanceLecture;
use App\Models\User;
use App\Support\RechercheTexte;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Mon vocabulaire : dictionnaire personnel, visible de moi seul (le super
 * administrateur n'y a pas accès). Un mot d'un autre compte est introuvable.
 */
class MotVocabulaireController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $filtres = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'statut' => ['nullable', Rule::enum(StatutMot::class)],
            'lettre' => ['nullable', 'string', 'regex:/^[a-z#]$/'],
            'livre' => ['nullable', 'uuid'],
            'seance' => ['nullable', 'uuid'],
            'a_revoir' => ['nullable', 'boolean'],
            'tri' => ['nullable', Rule::in(['alpha', 'recent', 'revision'])],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);
        $utilisateur = $this->utilisateur($request);

        $parStatut = $utilisateur->mots()->selectRaw('statut, COUNT(*) as nombre')->groupBy('statut')
            ->pluck('nombre', 'statut')->map(fn ($nombre) => (int) $nombre)->all();
        $compteurs = ['tous' => array_sum($parStatut)];
        foreach (StatutMot::cases() as $statut) {
            $compteurs[$statut->value] = $parStatut[$statut->value] ?? 0;
        }
        $compteurs['a_revoir'] = $utilisateur->mots()->aRevoir()->count();

        $lettres = $utilisateur->mots()->selectRaw('DISTINCT SUBSTR(mot_normalise, 1, 1) as lettre')->pluck('lettre')
            ->map(fn ($lettre) => preg_match('/^[a-z]$/', (string) $lettre) ? (string) $lettre : '#')
            ->unique()->sort()->values();

        $mots = $utilisateur->mots()->with('livre')
            ->when($filtres['q'] ?? null, function ($requete, string $q) {
                $requete->where(fn ($sous) => $sous
                    ->where('mot_normalise', 'like', RechercheTexte::contient(MotVocabulaire::normaliser($q)))
                    ->orWhere('definition', 'like', RechercheTexte::contient($q)));
            })
            ->when($filtres['statut'] ?? null, fn ($requete, string $statut) => $requete->where('statut', $statut))
            ->when($filtres['lettre'] ?? null, fn ($requete, string $lettre) => $lettre === '#'
                ? $requete->whereRaw("mot_normalise NOT REGEXP '^[a-z]'")
                : $requete->where('mot_normalise', 'like', RechercheTexte::commencePar($lettre)))
            ->when($filtres['livre'] ?? null, fn ($requete, string $livre) => $requete->where('livre_id', $livre))
            ->when($filtres['seance'] ?? null, fn ($requete, string $seance) => $requete
                ->whereHas('seances', fn ($sous) => $sous->whereKey($seance)))
            ->when($request->boolean('a_revoir'), fn ($requete) => $requete->aRevoir());

        match ($filtres['tri'] ?? 'alpha') {
            'recent' => $mots->latest()->orderBy('mot_normalise'),
            'revision' => $mots->orderByRaw('prochaine_revision_le IS NULL')->orderBy('prochaine_revision_le')->orderBy('mot_normalise'),
            default => $mots->orderBy('mot_normalise')->orderBy('mot'),
        };

        return MotVocabulaireResource::collection($mots->paginate($filtres['per_page'] ?? 30))
            ->additional(['compteurs' => $compteurs, 'lettres' => $lettres]);
    }

    public function store(MotVocabulaireRequest $request): JsonResponse
    {
        $utilisateur = $this->utilisateur($request);
        $donnees = $request->validated();

        $mot = DB::transaction(function () use ($utilisateur, $donnees) {
            $seances = $this->seances($utilisateur, $donnees);
            $mot = new MotVocabulaire(array_intersect_key($donnees, array_flip(MotVocabulaire::CHAMPS)));
            // Un nouveau mot est à revoir tout de suite.
            $mot->forceFill(['user_id' => $utilisateur->id, 'prochaine_revision_le' => now()])->save();
            $this->rattacher($mot, $seances, $utilisateur);

            return $mot;
        });

        return (new MotVocabulaireResource($mot->load(['livre', 'seances'])))->response()->setStatusCode(201);
    }

    public function show(Request $request, string $mot): MotVocabulaireResource
    {
        return new MotVocabulaireResource(
            $this->utilisateur($request)->mots()->with(['livre', 'seances'])->findOrFail($mot),
        );
    }

    public function update(Request $request, string $mot): MotVocabulaireResource
    {
        $utilisateur = $this->utilisateur($request);
        $modele = $utilisateur->mots()->findOrFail($mot);
        $donnees = app(MotVocabulaireRequest::class)->validated();

        DB::transaction(function () use ($utilisateur, $modele, $donnees) {
            $modele->fill(array_intersect_key($donnees, array_flip(MotVocabulaire::CHAMPS)));
            $seances = null;
            if (array_key_exists('seance_ids', $donnees)) {
                $contexte = ['seance_ids' => $donnees['seance_ids'], 'livre_id' => $modele->livre_id];
                $seances = $this->seances($utilisateur, $contexte);
                $modele->livre_id = $contexte['livre_id'];
            }
            $livreChange = $modele->isDirty('livre_id');
            $modele->save();

            if ($seances !== null) {
                $this->rattacher($modele, $seances, $utilisateur);
            } elseif ($livreChange) {
                // Les séances d'un autre livre ne correspondent plus au mot.
                $modele->seances()->detach(
                    $modele->seances()->with('entree')->get()
                        ->reject(fn (SeanceLecture $seance) => $seance->entree->livre_id === $modele->livre_id)
                        ->modelKeys(),
                );
            }
        });

        return new MotVocabulaireResource($modele->load(['livre', 'seances']));
    }

    public function destroy(Request $request, string $mot): JsonResponse
    {
        $this->utilisateur($request)->mots()->findOrFail($mot)->delete();

        return response()->json(null, 204);
    }

    /**
     * Séances choisies : toutes sur le livre d'origine du mot. Sans livre
     * indiqué, le mot prend celui des séances.
     *
     * @param  array<string, mixed>  $donnees  modifié : livre_id déduit si absent
     * @return Collection<int, SeanceLecture>
     */
    private function seances(User $utilisateur, array &$donnees): Collection
    {
        /** @var list<string> $ids */
        $ids = $donnees['seance_ids'] ?? [];
        $seances = $utilisateur->seances()->with('entree')->whereKey($ids)->get();
        $livres = $seances->map(fn (SeanceLecture $seance) => $seance->entree->livre_id)->unique();
        $livre = $donnees['livre_id'] ?? null;

        if ($livres->count() > 1 || ($livre !== null && $livres->isNotEmpty() && $livres->first() !== $livre)) {
            throw ValidationException::withMessages([
                'seance_ids' => 'Les séances doivent porter sur le livre d’origine du mot.',
            ]);
        }

        if ($livre === null && $livres->isNotEmpty()) {
            $donnees['livre_id'] = $livres->first();
        }

        return $seances;
    }

    /**
     * @param  Collection<int, SeanceLecture>  $seances
     */
    private function rattacher(MotVocabulaire $mot, Collection $seances, User $utilisateur): void
    {
        $mot->seances()->sync($seances->mapWithKeys(fn (SeanceLecture $seance) => [
            $seance->id => ['user_id' => $utilisateur->id, 'created_at' => now()],
        ])->all());
    }

    private function utilisateur(Request $request): User
    {
        /** @var User $utilisateur */
        $utilisateur = $request->user();

        return $utilisateur;
    }
}
