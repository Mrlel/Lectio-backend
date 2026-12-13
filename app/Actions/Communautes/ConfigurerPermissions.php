<?php

namespace App\Actions\Communautes;

use App\Enums\PermissionCommunaute;
use App\Enums\RoleCommunaute;
use App\Models\Communaute;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SurchargePermission;
use App\Services\AutorisationsCommunaute;
use App\Services\Journaliseur;
use Illuminate\Support\Facades\DB;

/**
 * Enregistre la matrice de permissions d'une communauté. Seuls les écarts par
 * rapport aux permissions par défaut sont stockés (table permissions_communaute).
 */
class ConfigurerPermissions
{
    public function __construct(
        private readonly AutorisationsCommunaute $autorisations,
        private readonly Journaliseur $journal,
    ) {}

    /**
     * @param  array<string, array<string, bool>>  $matrice  rôle => permission => accordée
     */
    public function executer(Communaute $communaute, array $matrice): void
    {
        $parDefaut = DB::table('permission_role')
            ->join('roles', 'roles.id', '=', 'permission_role.role_id')
            ->join('permissions', 'permissions.id', '=', 'permission_role.permission_id')
            ->get(['roles.code as role', 'permissions.code as permission'])
            ->map(fn ($ligne) => $ligne->role.'|'.$ligne->permission)
            ->all();

        $permissions = Permission::query()->pluck('id', 'code');

        DB::transaction(function () use ($communaute, $matrice, $parDefaut, $permissions) {
            SurchargePermission::sansCloisonnement()->where('communaute_id', $communaute->id)->delete();

            foreach (RoleCommunaute::attribuables() as $role) {
                foreach (PermissionCommunaute::cases() as $permission) {
                    if (! isset($matrice[$role->value][$permission->value])) {
                        continue;
                    }

                    $accordee = $matrice[$role->value][$permission->value];
                    $accordeeParDefaut = in_array($role->value.'|'.$permission->value, $parDefaut, true);

                    if ($accordee !== $accordeeParDefaut) {
                        $surcharge = new SurchargePermission;
                        $surcharge->forceFill([
                            'communaute_id' => $communaute->id,
                            'role_id' => Role::idPour($role),
                            'permission_id' => $permissions[$permission->value],
                            'accordee' => $accordee,
                        ])->save();
                    }
                }
            }

            $this->journal->enregistrer('communaute.permissions_modifiees', $communaute, [], $communaute->id);
        });

        $this->autorisations->oublier();
    }
}
