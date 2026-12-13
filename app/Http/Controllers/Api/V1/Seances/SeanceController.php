<?php

namespace App\Http\Controllers\Api\V1\Seances;

use App\Actions\Seances\EnregistrerSeance;
use App\Http\Controllers\Controller;
use App\Http\Requests\Seances\SeanceRequest;
use App\Http\Resources\SeanceResource;
use App\Models\CarnetLecture;
use App\Models\SeanceLecture;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Séances de lecture. Une séance se lit avec les droits de son carnet
 * (auteur, ou membres de la communauté s'il est partagé) ; seul l'auteur
 * l'écrit, et jamais dans un carnet archivé. Inaccessible = introuvable (404).
 */
class SeanceController extends Controller
{
    private const RELATIONS = ['entree.livre.auteurs', 'carnet'];

    public function index(Request $request, string $carnet): AnonymousResourceCollection
    {
        $request->validate(['per_page' => ['nullable', 'integer', 'min:1', 'max:50']]);
        $modele = $this->carnet($request, $carnet);

        $seances = $modele->seances()->with(self::RELATIONS)
            ->orderByDesc('date_lecture')->orderByDesc('heure_debut')->orderByDesc('created_at')
            ->paginate($request->integer('per_page', 20));

        return SeanceResource::collection($seances);
    }

    /** Séances d'un livre de ma bibliothèque, tous carnets confondus. */
    public function parLivre(Request $request, string $entree): AnonymousResourceCollection
    {
        $request->validate(['per_page' => ['nullable', 'integer', 'min:1', 'max:50']]);
        $modele = $this->utilisateur($request)->bibliotheque()->findOrFail($entree);

        $seances = $modele->seances()->with(self::RELATIONS)
            ->whereHas('carnet', fn ($q) => $q->whereNull('deleted_at'))
            ->orderByDesc('date_lecture')->orderByDesc('heure_debut')->orderByDesc('created_at')
            ->paginate($request->integer('per_page', 20));

        return SeanceResource::collection($seances);
    }

    public function store(Request $request, string $carnet, EnregistrerSeance $action): JsonResponse
    {
        $modele = $this->carnet($request, $carnet, 'modifier');
        $this->exigerNonArchive($modele);

        $seance = $action->creer($this->utilisateur($request), $modele, $this->valider());

        return (new SeanceResource($seance->load(self::RELATIONS)))->response()->setStatusCode(201);
    }

    public function show(Request $request, string $seance): SeanceResource
    {
        return new SeanceResource($this->seance($request, $seance));
    }

    public function update(Request $request, string $seance, EnregistrerSeance $action): SeanceResource
    {
        $modele = $this->seance($request, $seance, 'modifier');
        $this->exigerNonArchive($modele->carnet);

        $action->modifier($modele, $this->valider());

        return new SeanceResource($modele->refresh()->load(self::RELATIONS));
    }

    public function destroy(Request $request, string $seance): JsonResponse
    {
        $modele = $this->seance($request, $seance, 'modifier');
        $this->exigerNonArchive($modele->carnet);
        $modele->delete();

        return response()->json(null, 204);
    }

    private function carnet(Request $request, string $identifiant, string $capacite = 'voir'): CarnetLecture
    {
        $carnet = CarnetLecture::query()->with(['communaute', 'auteur'])->find($identifiant);

        if ($carnet === null || Gate::forUser($this->utilisateur($request))->denies($capacite, $carnet)) {
            throw new NotFoundHttpException;
        }

        return $carnet;
    }

    private function seance(Request $request, string $identifiant, string $capacite = 'voir'): SeanceLecture
    {
        $seance = SeanceLecture::query()->with(self::RELATIONS)->find($identifiant);

        if ($seance === null || $seance->carnet->trashed()
            || Gate::forUser($this->utilisateur($request))->denies($capacite, $seance->carnet)) {
            throw new NotFoundHttpException;
        }

        return $seance;
    }

    /**
     * Validation après le contrôle d'accès : une ressource inaccessible
     * répond 404 avant toute erreur de validation (anti-énumération).
     *
     * @return array<string, mixed>
     */
    private function valider(): array
    {
        return app(SeanceRequest::class)->validated();
    }

    private function exigerNonArchive(CarnetLecture $carnet): void
    {
        if ($carnet->estArchive()) {
            throw ValidationException::withMessages([
                'carnet_lecture_id' => 'Ce carnet est archivé : désarchivez-le pour y consigner des séances.',
            ]);
        }
    }

    private function utilisateur(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
