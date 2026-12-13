<?php

namespace App\Http\Controllers\Api\V1\Objectifs;

use App\Http\Controllers\Controller;
use App\Http\Requests\Objectifs\ObjectifRequest;
use App\Http\Resources\ObjectifResource;
use App\Models\ObjectifLecture;
use App\Models\User;
use App\Services\Objectifs\CalculObjectifs;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/** Objectifs de lecture : donnée personnelle, jamais visible d'un autre compte. */
class ObjectifController extends Controller
{
    public function __construct(private readonly CalculObjectifs $calcul) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $objectifs = $this->utilisateur($request)->objectifs()
            ->orderByDesc('actif')->orderBy('created_at')
            ->get()
            ->each(fn (ObjectifLecture $objectif) => $this->calcul->courante($objectif));

        return ObjectifResource::collection($objectifs);
    }

    public function store(ObjectifRequest $request): JsonResponse
    {
        $objectif = new ObjectifLecture($request->validated());
        $objectif->user_id = $this->utilisateur($request)->id;
        $objectif->date_debut = today();
        $this->enregistrer($objectif);
        $this->calcul->courante($objectif);

        return (new ObjectifResource($objectif))->response()->setStatusCode(201);
    }

    public function show(Request $request, string $objectif): ObjectifResource
    {
        $modele = $this->utilisateur($request)->objectifs()->findOrFail($objectif);
        $historique = $this->calcul->historique($modele);
        $modele->setRelation('courante', $historique->first());

        $ressource = new ObjectifResource($modele);
        $ressource->historique = $historique;

        return $ressource;
    }

    public function update(ObjectifRequest $request, string $objectif): ObjectifResource
    {
        $modele = $this->utilisateur($request)->objectifs()->findOrFail($objectif);
        $modele->fill($request->validated());
        $this->enregistrer($modele);
        $this->calcul->courante($modele);

        return new ObjectifResource($modele);
    }

    public function destroy(Request $request, string $objectif): Response
    {
        $this->utilisateur($request)->objectifs()->findOrFail($objectif)->delete();

        return response()->noContent();
    }

    /** Deux requêtes simultanées peuvent passer la validation : l'index unique tranche. */
    private function enregistrer(ObjectifLecture $objectif): void
    {
        try {
            $objectif->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'type' => 'Vous suivez déjà un objectif de ce type sur cette période : modifiez-le, ou mettez-le en pause.',
            ]);
        }
    }

    private function utilisateur(Request $request): User
    {
        /** @var User $utilisateur */
        $utilisateur = $request->user();

        return $utilisateur;
    }
}
