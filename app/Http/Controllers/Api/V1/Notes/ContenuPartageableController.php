<?php

namespace App\Http\Controllers\Api\V1\Notes;

use App\Enums\VisibiliteNote;
use App\Http\Controllers\Controller;
use App\Models\Citation;
use App\Models\Communaute;
use App\Models\NoteLecture;
use App\Models\SeanceLecture;
use App\Models\User;
use App\Support\RechercheTexte;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Socle commun des notes et des citations : mes contenus (recherche et
 * filtres), lecture selon la visibilité, écriture par l'auteur seul,
 * contenus partagés avec une communauté. Inaccessible = introuvable (404),
 * vérifié avant toute validation du corps de la requête.
 *
 * @template TModele of NoteLecture|Citation
 */
abstract class ContenuPartageableController extends Controller
{
    protected const RELATIONS = ['livre.auteurs', 'communaute', 'seance'];

    /** @return Builder<TModele> */
    abstract protected function requeteModele(): Builder;

    /** @return TModele */
    abstract protected function nouveau(): NoteLecture|Citation;

    /** @param TModele $contenu */
    abstract protected function ressource(NoteLecture|Citation $contenu): JsonResource;

    /** @param LengthAwarePaginator<int, TModele>|Collection<int, TModele> $contenus */
    abstract protected function collection(LengthAwarePaginator|Collection $contenus): AnonymousResourceCollection;

    /** @return class-string<FormRequest> */
    abstract protected function classeRequete(): string;

    /** @return list<string> */
    abstract protected function colonnesRecherche(): array;

    /**
     * Champs propres au type de contenu.
     *
     * @param  TModele  $contenu
     * @param  array<string, mixed>  $donnees
     */
    abstract protected function remplir(NoteLecture|Citation $contenu, array $donnees, bool $creation): void;

    /**
     * Filtres propres (en plus de q, livre, séance et visibilité).
     *
     * @return array<string, mixed>
     */
    protected function reglesFiltres(): array
    {
        return [];
    }

    /** @param Builder<TModele> $requete */
    protected function filtrer(Request $request, Builder $requete): void {}

    /** @return list<string> */
    protected function relations(): array
    {
        return self::RELATIONS;
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'livre' => ['nullable', 'uuid'],
            'seance' => ['nullable', 'uuid'],
            'visibilite' => ['nullable', Rule::enum(VisibiliteNote::class)],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            ...$this->reglesFiltres(),
        ]);

        $requete = $this->requeteModele()
            ->where('user_id', $this->utilisateur($request)->id)
            ->with($this->relations())
            ->when($request->filled('livre'), fn ($q) => $q->where('livre_id', $request->string('livre')->value()))
            ->when($request->filled('seance'), fn ($q) => $q->where('seance_lecture_id', $request->string('seance')->value()))
            ->when($request->filled('visibilite'), fn ($q) => $q->where('visibilite', $request->string('visibilite')->value()))
            ->when($request->filled('q'), function ($q) use ($request) {
                $motif = RechercheTexte::contient($request->string('q')->value());
                $q->where(function ($q) use ($motif) {
                    foreach ($this->colonnesRecherche() as $colonne) {
                        $q->orWhere($colonne, 'like', $motif);
                    }
                    $q->orWhereHas('livre', fn ($l) => $l->withTrashed()->where('titre', 'like', $motif));
                });
            });
        $this->filtrer($request, $requete);

        return $this->collection(
            $requete->orderByDesc('created_at')->orderByDesc('id')->paginate($request->integer('per_page', 20))->withQueryString()
        );
    }

    public function store(Request $request): JsonResponse
    {
        $donnees = $this->valider();
        $contenu = $this->nouveau();
        $contenu->forceFill([
            'user_id' => $this->utilisateur($request)->id,
            'livre_id' => $donnees['livre_id'],
        ]);
        $this->enregistrer($contenu, $donnees, true);

        return $this->ressource($contenu->load($this->relations()))->response()->setStatusCode(201);
    }

    public function show(Request $request, string $id): JsonResource
    {
        return $this->ressource($this->trouver($request, $id));
    }

    public function update(Request $request, string $id): JsonResource
    {
        $contenu = $this->trouver($request, $id, 'modifier');
        $this->enregistrer($contenu, $this->valider(), false);

        return $this->ressource($contenu->refresh()->load($this->relations()));
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $this->trouver($request, $id, 'modifier')->delete();

        return response()->json(null, 204);
    }

    /** Contenus partagés avec la communauté active (onglet de l'espace). */
    public function partages(Request $request, Communaute $communaute): AnonymousResourceCollection
    {
        $request->validate(['per_page' => ['nullable', 'integer', 'min:1', 'max:50']]);

        return $this->collection(
            $this->requeteModele()->partagesAvec($communaute->id)
                ->with([...$this->relations(), 'auteur'])
                ->orderByDesc('partagee_le')->orderByDesc('id')
                ->paginate($request->integer('per_page', 20))
        );
    }

    /**
     * @param  TModele  $contenu
     * @param  array<string, mixed>  $donnees
     */
    private function enregistrer(NoteLecture|Citation $contenu, array $donnees, bool $creation): void
    {
        $this->remplir($contenu, $donnees, $creation);

        if (array_key_exists('seance_lecture_id', $donnees)) {
            $seanceId = $donnees['seance_lecture_id'];
            $seance = $seanceId === null ? null : SeanceLecture::query()->with('entree')->find($seanceId);

            if ($seance !== null && $seance->entree->livre_id !== $contenu->livre_id) {
                throw ValidationException::withMessages(['seance_lecture_id' => 'Cette séance porte sur un autre livre.']);
            }
            $contenu->forceFill(['seance_lecture_id' => $seanceId]);
        }

        if (array_key_exists('visibilite', $donnees)) {
            $contenu->partager(VisibiliteNote::from($donnees['visibilite']), $donnees['communaute_id'] ?? null);
        }

        $contenu->save();
    }

    /**
     * Validation après le contrôle d'accès (anti-énumération).
     *
     * @return array<string, mixed>
     */
    private function valider(): array
    {
        return app($this->classeRequete())->validated();
    }

    /** @return TModele */
    private function trouver(Request $request, string $id, string $capacite = 'voir'): NoteLecture|Citation
    {
        $contenu = $this->requeteModele()->with([...$this->relations(), 'auteur'])->find($id);

        if ($contenu === null || Gate::forUser($this->utilisateur($request))->denies($capacite, $contenu)) {
            throw new NotFoundHttpException;
        }

        return $contenu;
    }

    protected function utilisateur(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
