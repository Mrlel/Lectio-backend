<?php

namespace App\Http\Controllers\Api\V1\Communautes;

use App\Actions\Communautes\ConfigurerPermissions;
use App\Enums\PermissionCommunaute;
use App\Enums\RoleCommunaute;
use App\Http\Controllers\Controller;
use App\Http\Requests\Communautes\ConfigurerPermissionsRequest;
use App\Models\Communaute;
use App\Services\AutorisationsCommunaute;
use Illuminate\Http\JsonResponse;

/**
 * Matrice des permissions par rôle, configurable par le propriétaire.
 */
class PermissionController extends Controller
{
    public function index(Communaute $communaute, AutorisationsCommunaute $autorisations): JsonResponse
    {
        $this->authorize('administrer', $communaute);

        return response()->json(['data' => $this->presenter($communaute, $autorisations)]);
    }

    public function update(ConfigurerPermissionsRequest $request, Communaute $communaute, ConfigurerPermissions $action, AutorisationsCommunaute $autorisations): JsonResponse
    {
        $this->authorize('administrer', $communaute);

        $action->executer($communaute, $request->matrice());

        return response()->json(['data' => $this->presenter($communaute, $autorisations)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function presenter(Communaute $communaute, AutorisationsCommunaute $autorisations): array
    {
        return [
            'roles' => array_map(fn (RoleCommunaute $role) => ['code' => $role->value, 'libelle' => $role->libelle()], RoleCommunaute::attribuables()),
            'permissions' => array_map(fn (PermissionCommunaute $p) => [
                'code' => $p->value,
                'libelle' => $p->libelle(),
                'groupe' => $p->groupe(),
            ], PermissionCommunaute::cases()),
            'matrice' => $autorisations->matrice($communaute->id),
        ];
    }
}
