<?php

namespace App\Http\Controllers\Api\V1\Communautes;

use App\Actions\Communautes\ChangerRoleMembre;
use App\Actions\Communautes\ExclureMembre;
use App\Enums\StatutMembre;
use App\Http\Controllers\Controller;
use App\Http\Requests\Communautes\ChangerRoleMembreRequest;
use App\Http\Requests\Communautes\ExclureMembreRequest;
use App\Http\Resources\MembreCommunauteResource;
use App\Models\Communaute;
use App\Models\MembreCommunaute;
use App\Support\Tenancy\CommunauteCourante;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Membres de la communauté active. {membre} est résolu dans le périmètre de la
 * communauté (scope global + liaison imbriquée) : un identifiant de membre d'une
 * autre communauté donne un 404.
 */
class MembreController extends Controller
{
    public function index(Request $request, Communaute $communaute): AnonymousResourceCollection
    {
        $this->authorize('voirMembres', $communaute);

        $validees = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', 'string', 'in:proprietaire,administrateur,moderateur,membre'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $membres = MembreCommunaute::query()
            ->with(['utilisateur', 'role'])
            ->where('statut', StatutMembre::Actif)
            ->when($validees['role'] ?? null, fn ($requete, string $role) => $requete->whereHas('role', fn ($r) => $r->where('code', $role)))
            ->when($validees['q'] ?? null, function ($requete, string $recherche) {
                $motif = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $recherche).'%';
                $requete->whereHas('utilisateur', fn ($u) => $u->where('name', 'like', $motif)->orWhere('pseudo', 'like', $motif));
            })
            ->join('roles', 'roles.id', '=', 'membres_communaute.role_id')
            ->orderByDesc('roles.niveau')
            ->orderBy('membres_communaute.rejoint_le')
            ->select('membres_communaute.*')
            ->paginate($validees['per_page'] ?? 30);

        return MembreCommunauteResource::collection($membres);
    }

    public function update(ChangerRoleMembreRequest $request, Communaute $communaute, MembreCommunaute $membre, ChangerRoleMembre $action): MembreCommunauteResource
    {
        $this->authorize('changerRole', $membre);

        $acteur = app(CommunauteCourante::class)->membre() ?? abort(403);
        $membre = $action->executer($acteur, $membre, $request->role());

        return new MembreCommunauteResource($membre->load('utilisateur'));
    }

    public function destroy(ExclureMembreRequest $request, Communaute $communaute, MembreCommunaute $membre, ExclureMembre $action): JsonResponse
    {
        $this->authorize('exclure', $membre);

        $acteur = app(CommunauteCourante::class)->membre() ?? abort(403);
        $action->executer($acteur, $membre, $request->validated('motif'));

        return response()->json(null, 204);
    }
}
