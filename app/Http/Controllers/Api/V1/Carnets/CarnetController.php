<?php

namespace App\Http\Controllers\Api\V1\Carnets;

use App\Http\Controllers\Controller;
use App\Http\Requests\Carnets\CarnetRequest;
use App\Http\Resources\CarnetResource;
use App\Models\CarnetLecture;
use App\Models\Communaute;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Carnets de lecture. Un carnet inaccessible est introuvable (404) : on ne
 * révèle jamais l'existence du carnet privé d'un autre utilisateur.
 */
class CarnetController extends Controller
{
    /** Mes carnets, en cours ou archivés. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate(['archives' => ['nullable', 'boolean']]);

        $carnets = $this->utilisateur($request)->carnets()
            ->with('communaute')
            ->withCount('seances')->withSum('seances', 'pages_lues')->withSum('seances', 'duree_minutes')
            ->when(
                $request->boolean('archives'),
                fn ($q) => $q->whereNotNull('archive_le')->orderByDesc('archive_le'),
                fn ($q) => $q->whereNull('archive_le')->orderByDesc('updated_at'),
            )
            ->limit(200)
            ->get();

        return CarnetResource::collection($carnets);
    }

    public function store(CarnetRequest $request): JsonResponse
    {
        $carnet = new CarnetLecture($request->safe()->only(['titre', 'description', 'couleur']));
        $carnet->forceFill(['user_id' => $this->utilisateur($request)->id]);
        $carnet->partagerAvec($request->validated('communaute_id'));
        $carnet->save();

        return (new CarnetResource($carnet->load('communaute')))->response()->setStatusCode(201);
    }

    public function show(Request $request, string $carnet): CarnetResource
    {
        $modele = $this->carnet($request, $carnet);
        $modele->loadCount('seances')->loadSum('seances', 'pages_lues')->loadSum('seances', 'duree_minutes');

        return new CarnetResource($modele);
    }

    public function update(CarnetRequest $request, string $carnet): CarnetResource
    {
        $modele = $this->carnet($request, $carnet, 'modifier');
        $donnees = $request->validated();

        $modele->fill(Arr::only($donnees, ['titre', 'description', 'couleur']));
        if (array_key_exists('communaute_id', $donnees)) {
            $modele->partagerAvec($donnees['communaute_id']);
        }
        $modele->save();

        return new CarnetResource($modele->load('communaute'));
    }

    public function archiver(Request $request, string $carnet): CarnetResource
    {
        $modele = $this->carnet($request, $carnet, 'modifier');
        $modele->forceFill(['archive_le' => $modele->archive_le ?? now()])->save();

        return new CarnetResource($modele);
    }

    public function desarchiver(Request $request, string $carnet): CarnetResource
    {
        $modele = $this->carnet($request, $carnet, 'modifier');
        $modele->forceFill(['archive_le' => null])->save();

        return new CarnetResource($modele);
    }

    public function destroy(Request $request, string $carnet): JsonResponse
    {
        $this->carnet($request, $carnet, 'modifier')->delete();

        return response()->json(null, 204);
    }

    /** Carnets partagés avec la communauté active (onglet « Carnets » de l'espace). */
    public function partages(Communaute $communaute): AnonymousResourceCollection
    {
        $carnets = CarnetLecture::query()
            ->partagesAvec($communaute->id)
            ->whereNull('archive_le')
            ->with(['auteur', 'communaute'])
            ->withCount('seances')->withSum('seances', 'pages_lues')->withSum('seances', 'duree_minutes')
            ->orderByDesc('updated_at')
            ->limit(200)
            ->get();

        return CarnetResource::collection($carnets);
    }

    /**
     * Résout un carnet que l'utilisateur peut voir (ou modifier) ; 404 sinon.
     */
    private function carnet(Request $request, string $identifiant, string $capacite = 'voir'): CarnetLecture
    {
        $carnet = CarnetLecture::query()->with(['communaute', 'auteur'])->find($identifiant);

        if ($carnet === null || Gate::forUser($this->utilisateur($request))->denies($capacite, $carnet)) {
            throw new NotFoundHttpException;
        }

        return $carnet;
    }

    private function utilisateur(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
