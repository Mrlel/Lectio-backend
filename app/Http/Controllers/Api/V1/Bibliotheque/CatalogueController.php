<?php

namespace App\Http\Controllers\Api\V1\Bibliotheque;

use App\Actions\Bibliotheque\EnregistrerFicheLivre;
use App\Http\Controllers\Controller;
use App\Http\Requests\Bibliotheque\CouvertureRequest;
use App\Http\Requests\Bibliotheque\ModifierFicheLivreRequest;
use App\Http\Resources\LivreResource;
use App\Models\Auteur;
use App\Models\Categorie;
use App\Models\Genre;
use App\Models\Livre;
use App\Models\LivreBibliotheque;
use App\Models\User;
use App\Rules\IsbnValide;
use App\Services\Isbn;
use App\Services\OpenLibrary;
use App\Services\TraitementImage;
use App\Support\RechercheTexte;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class CatalogueController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $validees = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:30'],
        ]);
        $saisie = (string) $validees['q'];
        $motif = RechercheTexte::contient($saisie);
        $isbn = Isbn::normaliser($saisie);

        $livres = Livre::query()
            ->select('livres.*')
            ->addSelect(['mon_entree_id' => LivreBibliotheque::query()->select('id')
                ->whereColumn('livre_id', 'livres.id')
                ->where('user_id', $this->utilisateur($request)->id)
                ->limit(1)])
            ->where(function (Builder $q) use ($motif, $isbn) {
                $q->where('titre', 'like', $motif)
                    ->orWhere('sous_titre', 'like', $motif)
                    ->orWhereHas('auteurs', fn (Builder $a) => $a->where('nom_complet', 'like', $motif));

                if ($isbn !== null) {
                    $q->orWhere('isbn_13', $isbn['isbn_13']);
                }
            })
            ->with(['auteurs', 'genres', 'categorie'])
            ->withCount('entreesBibliotheque')
            ->orderByDesc('entrees_bibliotheque_count')
            ->orderBy('titre')
            ->paginate($validees['per_page'] ?? 10);

        return LivreResource::collection($livres);
    }

    /**
     * Pré-remplissage par ISBN : fiche déjà au catalogue en priorité (à ajouter
     * telle quelle), sinon proposition d'Open Library (à vérifier par l'utilisateur).
     */
    public function rechercherIsbn(Request $request, OpenLibrary $openLibrary): JsonResponse
    {
        $validees = $request->validate(['isbn' => ['required', 'string', 'max:20', new IsbnValide]]);
        /** @var array{isbn_13: string, isbn_10: string|null} $isbn */
        $isbn = Isbn::normaliser((string) $validees['isbn']);

        $livre = Livre::query()
            ->addSelect(['livres.*', 'mon_entree_id' => LivreBibliotheque::query()->select('id')
                ->whereColumn('livre_id', 'livres.id')
                ->where('user_id', $this->utilisateur($request)->id)
                ->limit(1)])
            ->with(['auteurs', 'genres', 'categorie'])
            ->where('isbn_13', $isbn['isbn_13'])
            ->first();

        if ($livre !== null) {
            return response()->json(['data' => ['source' => 'catalogue', 'livre' => new LivreResource($livre)]]);
        }

        $proposition = $openLibrary->rechercherIsbn($isbn['isbn_13']);

        if ($proposition === null) {
            return response()->json(['message' => 'Aucune information trouvée pour cet ISBN : vous pouvez saisir la fiche vous-même.'], 404);
        }

        return response()->json(['data' => ['source' => 'open_library', 'proposition' => $proposition]]);
    }

    public function update(ModifierFicheLivreRequest $request, Livre $livre, EnregistrerFicheLivre $fiches): LivreResource
    {
        $this->authorize('modifier', $livre);

        DB::transaction(fn () => $fiches->modifier($livre, $request->validated(), $this->utilisateur($request)));

        return new LivreResource($livre->refresh()->load(['auteurs', 'genres', 'categorie']));
    }

    public function enregistrerCouverture(CouvertureRequest $request, Livre $livre, TraitementImage $images): LivreResource
    {
        $this->authorize('modifier', $livre);

        $ancienne = $livre->couverture_chemin;
        /** @var UploadedFile $fichier */
        $fichier = $request->file('couverture');
        $livre->forceFill(['couverture_chemin' => $images->enregistrerCouverture($fichier)])->save();
        $images->supprimer($ancienne);

        return new LivreResource($livre->load(['auteurs', 'genres', 'categorie']));
    }

    public function supprimerCouverture(Livre $livre, TraitementImage $images): LivreResource
    {
        $this->authorize('modifier', $livre);

        $images->supprimer($livre->couverture_chemin);
        $livre->forceFill(['couverture_chemin' => null])->save();

        return new LivreResource($livre->load(['auteurs', 'genres', 'categorie']));
    }

    /** Suggestions d'auteurs pendant la saisie. */
    public function auteurs(Request $request): JsonResponse
    {
        $validees = $request->validate(['q' => ['required', 'string', 'min:2', 'max:100']]);
        $motif = RechercheTexte::contient((string) $validees['q']);

        $auteurs = Auteur::query()->where('nom_complet', 'like', $motif)
            ->orderBy('nom_tri')->limit(10)->get(['id', 'nom_complet']);

        return response()->json(['data' => $auteurs->map(fn (Auteur $auteur) => [
            'id' => $auteur->id,
            'nom_complet' => $auteur->nom_complet,
        ])->values()]);
    }

    public function categories(): JsonResponse
    {
        return response()->json(['data' => Categorie::query()->proposees()->get(['id', 'nom'])
            ->map(fn (Categorie $categorie) => ['id' => $categorie->id, 'nom' => $categorie->nom])->values()]);
    }

    public function genres(): JsonResponse
    {
        return response()->json(['data' => Genre::query()->proposees()->get(['id', 'nom'])
            ->map(fn (Genre $genre) => ['id' => $genre->id, 'nom' => $genre->nom])->values()]);
    }

    private function utilisateur(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
