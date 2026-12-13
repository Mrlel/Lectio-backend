<?php

namespace App\Http\Controllers\Api\V1\Bibliotheque;

use App\Actions\Bibliotheque\AjouterLivre;
use App\Actions\Bibliotheque\AppliquerSuiviLecture;
use App\Actions\Bibliotheque\RetirerLivre;
use App\Enums\StatutLecture;
use App\Http\Controllers\Controller;
use App\Http\Requests\Bibliotheque\AjouterLivreRequest;
use App\Http\Requests\Bibliotheque\ModifierSuiviRequest;
use App\Http\Resources\EntreeBibliothequeResource;
use App\Models\Auteur;
use App\Models\Genre;
use App\Models\Livre;
use App\Models\LivreBibliotheque;
use App\Models\User;
use App\Services\Isbn;
use App\Support\RechercheTexte;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * Bibliothèque personnelle. Toutes les requêtes partent de
 * $utilisateur->bibliotheque() : une entrée d'un autre utilisateur est
 * introuvable (404), jamais seulement interdite.
 */
class BibliothequeController extends Controller
{
    private const RELATIONS = ['livre.auteurs', 'livre.genres', 'livre.categorie'];

    public function index(Request $request): AnonymousResourceCollection
    {
        $filtres = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'statut' => ['nullable', Rule::enum(StatutLecture::class)],
            'auteur' => ['nullable', 'uuid'],
            'genre' => ['nullable', 'integer'],
            'tri' => ['nullable', Rule::in(['ajout', 'lecture', 'titre'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:60'],
        ]);
        $utilisateur = $this->utilisateur($request);

        $requete = fn () => $this->filtrer($utilisateur->bibliotheque(), $filtres);

        $liste = $requete()
            ->when($filtres['statut'] ?? null, fn ($q, string $statut) => $q->where('statut', $statut))
            ->with(self::RELATIONS);

        match ($filtres['tri'] ?? 'ajout') {
            'lecture' => $liste->orderByRaw('derniere_lecture_le IS NULL')
                ->orderByDesc('derniere_lecture_le')->orderByDesc('created_at'),
            'titre' => $liste->orderBy(Livre::withTrashed()->select('titre')->whereColumn('livres.id', 'livres_bibliotheque.livre_id')),
            default => $liste->orderByDesc('created_at')->orderByDesc('id'),
        };

        // Compteurs par statut, calculés avec les mêmes filtres (hors statut).
        /** @var array<string, int> $parStatut */
        $parStatut = $requete()->toBase()->selectRaw('statut, COUNT(*) AS nombre')->groupBy('statut')
            ->pluck('nombre', 'statut')->map(fn ($nombre) => (int) $nombre)->all();

        $compteurs = ['tous' => array_sum($parStatut)];
        foreach (StatutLecture::cases() as $statut) {
            $compteurs[$statut->value] = $parStatut[$statut->value] ?? 0;
        }

        return EntreeBibliothequeResource::collection($liste->paginate($filtres['per_page'] ?? 24))
            ->additional(['compteurs' => $compteurs]);
    }

    /** Auteurs et genres présents dans la bibliothèque : options des filtres. */
    public function filtres(Request $request): JsonResponse
    {
        $livres = $this->utilisateur($request)->bibliotheque()->select('livre_id');

        $auteurs = Auteur::query()
            ->whereHas('livres', fn ($q) => $q->withTrashed()->whereIn('livres.id', $livres))
            ->orderBy('nom_tri')->limit(500)->get(['id', 'nom_complet']);

        $genres = Genre::query()
            ->whereIn('id', fn ($q) => $q->select('genre_id')->from('genre_livre')->whereIn('livre_id', $livres))
            ->orderBy('nom')->get(['id', 'nom']);

        return response()->json(['data' => [
            'auteurs' => $auteurs->map(fn (Auteur $auteur) => ['id' => $auteur->id, 'nom_complet' => $auteur->nom_complet])->values(),
            'genres' => $genres->map(fn (Genre $genre) => ['id' => $genre->id, 'nom' => $genre->nom])->values(),
        ]]);
    }

    /**
     * Tous mes livres sous forme compacte, pour les listes de choix (nouvelle
     * séance) : ceux en cours d'abord, puis par dernière lecture.
     */
    public function choix(Request $request): JsonResponse
    {
        $entrees = $this->utilisateur($request)->bibliotheque()
            ->with('livre.auteurs')
            ->orderByRaw("statut = 'en_cours' DESC")
            ->orderByRaw('derniere_lecture_le IS NULL')
            ->orderByDesc('derniere_lecture_le')
            ->orderByDesc('created_at')
            ->limit(1000)
            ->get();

        return response()->json(['data' => $entrees->map(fn (LivreBibliotheque $entree) => [
            'id' => $entree->id,
            'livre_id' => $entree->livre_id,
            'titre' => $entree->livre->titre,
            'auteurs' => $entree->livre->auteurs->pluck('nom_complet')->values(),
            'statut' => $entree->statut->value,
            'page_actuelle' => $entree->page_actuelle,
            'nombre_pages' => $entree->livre->nombre_pages,
        ])->values()]);
    }

    public function store(AjouterLivreRequest $request, AjouterLivre $action): JsonResponse
    {
        $utilisateur = $this->utilisateur($request);
        $entree = $action->executer($utilisateur, $request->validated());

        return $this->fiche($utilisateur, $entree)->response()->setStatusCode(201);
    }

    public function show(Request $request, string $entree): EntreeBibliothequeResource
    {
        $utilisateur = $this->utilisateur($request);

        return $this->fiche($utilisateur, $this->entree($utilisateur, $entree));
    }

    public function update(ModifierSuiviRequest $request, string $entree, AppliquerSuiviLecture $suivi): EntreeBibliothequeResource
    {
        $utilisateur = $this->utilisateur($request);
        $modele = $this->entree($utilisateur, $entree);

        $suivi->appliquer($modele, $request->validated())->save();

        return $this->fiche($utilisateur, $modele);
    }

    public function destroy(Request $request, string $entree, RetirerLivre $action): JsonResponse
    {
        $utilisateur = $this->utilisateur($request);
        $action->executer($utilisateur, $this->entree($utilisateur, $entree));

        return response()->json(null, 204);
    }

    /**
     * @param  HasMany<LivreBibliotheque, User>  $bibliotheque
     * @param  array<string, mixed>  $filtres
     * @return HasMany<LivreBibliotheque, User>
     */
    private function filtrer(HasMany $bibliotheque, array $filtres): HasMany
    {
        if (isset($filtres['auteur'])) {
            $bibliotheque->whereIn('livre_id', fn ($q) => $q->select('livre_id')->from('auteur_livre')->where('auteur_id', $filtres['auteur']));
        }

        if (isset($filtres['genre'])) {
            $bibliotheque->whereIn('livre_id', fn ($q) => $q->select('livre_id')->from('genre_livre')->where('genre_id', $filtres['genre']));
        }

        if (isset($filtres['q']) && trim((string) $filtres['q']) !== '') {
            $saisie = (string) $filtres['q'];
            $motif = RechercheTexte::contient($saisie);
            $isbn = Isbn::normaliser($saisie);

            $bibliotheque->whereHas('livre', function (Builder $livre) use ($motif, $isbn) {
                $livre->where(function (Builder $q) use ($motif, $isbn) {
                    $q->where('titre', 'like', $motif)
                        ->orWhere('sous_titre', 'like', $motif)
                        ->orWhereHas('auteurs', fn (Builder $a) => $a->where('nom_complet', 'like', $motif));

                    if ($isbn !== null) {
                        $q->orWhere('isbn_13', $isbn['isbn_13']);
                    }
                });
            });
        }

        return $bibliotheque;
    }

    private function entree(User $utilisateur, string $identifiant): LivreBibliotheque
    {
        return $utilisateur->bibliotheque()->with(self::RELATIONS)->findOrFail($identifiant);
    }

    private function fiche(User $utilisateur, LivreBibliotheque $entree): EntreeBibliothequeResource
    {
        $entree->load(self::RELATIONS)->loadCount('seances');
        $entree->setAttribute('notes_count', $utilisateur->notes()->where('livre_id', $entree->livre_id)->count());
        $entree->setAttribute('citations_count', $utilisateur->citations()->where('livre_id', $entree->livre_id)->count());

        return new EntreeBibliothequeResource($entree, $utilisateur->can('modifier', $entree->livre));
    }

    private function utilisateur(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
