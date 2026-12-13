<?php

namespace App\Services;

use App\Enums\PermissionCommunaute;
use App\Enums\RoleCommunaute;
use App\Models\MembreCommunaute;
use App\Models\SurchargePermission;
use Illuminate\Support\Facades\DB;

/**
 * Résout les permissions effectives d'un membre dans sa communauté.
 *
 * Ordre de résolution :
 *  1. le propriétaire dispose de toutes les permissions ;
 *  2. une surcharge propre à la communauté (permissions_communaute) l'emporte ;
 *  3. sinon, la permission par défaut du rôle (permission_role) s'applique.
 *
 * Les résultats sont mis en cache pour la durée de la requête.
 */
class AutorisationsCommunaute
{
    /** @var array<string, list<string>>|null rôle => codes de permissions */
    private ?array $parDefaut = null;

    /** @var array<string, array<string, array<string, bool>>> communauté => rôle => permission => accordée */
    private array $surcharges = [];

    public function peut(MembreCommunaute $membre, PermissionCommunaute $permission): bool
    {
        if (! $membre->estActif()) {
            return false;
        }

        $role = $membre->roleCommunaute();

        if ($role === RoleCommunaute::Proprietaire) {
            return true;
        }

        $surcharge = $this->surchargesDe($membre->communaute_id)[$role->value][$permission->value] ?? null;

        if ($surcharge !== null) {
            return $surcharge;
        }

        return in_array($permission->value, $this->parDefaut()[$role->value] ?? [], true);
    }

    /**
     * Matrice effective rôle × permission d'une communauté (hors propriétaire).
     *
     * @return array<string, array<string, bool>>
     */
    public function matrice(string $communauteId): array
    {
        $matrice = [];

        foreach (RoleCommunaute::attribuables() as $role) {
            foreach (PermissionCommunaute::cases() as $permission) {
                $matrice[$role->value][$permission->value] =
                    $this->surchargesDe($communauteId)[$role->value][$permission->value]
                    ?? in_array($permission->value, $this->parDefaut()[$role->value] ?? [], true);
            }
        }

        return $matrice;
    }

    public function oublier(): void
    {
        $this->parDefaut = null;
        $this->surcharges = [];
    }

    /**
     * @return array<string, list<string>>
     */
    private function parDefaut(): array
    {
        if ($this->parDefaut !== null) {
            return $this->parDefaut;
        }

        $lignes = DB::table('permission_role')
            ->join('roles', 'roles.id', '=', 'permission_role.role_id')
            ->join('permissions', 'permissions.id', '=', 'permission_role.permission_id')
            ->get(['roles.code as role', 'permissions.code as permission']);

        $parDefaut = [];
        foreach ($lignes as $ligne) {
            $parDefaut[(string) $ligne->role][] = (string) $ligne->permission;
        }

        return $this->parDefaut = $parDefaut;
    }

    /**
     * @return array<string, array<string, bool>>
     */
    private function surchargesDe(string $communauteId): array
    {
        if (isset($this->surcharges[$communauteId])) {
            return $this->surcharges[$communauteId];
        }

        $lignes = SurchargePermission::sansCloisonnement()
            ->where('permissions_communaute.communaute_id', $communauteId)
            ->join('roles', 'roles.id', '=', 'permissions_communaute.role_id')
            ->join('permissions', 'permissions.id', '=', 'permissions_communaute.permission_id')
            ->get(['roles.code as role', 'permissions.code as permission', 'permissions_communaute.accordee']);

        $surcharges = [];
        foreach ($lignes as $ligne) {
            $surcharges[(string) $ligne->getAttribute('role')][(string) $ligne->getAttribute('permission')] = (bool) $ligne->accordee;
        }

        return $this->surcharges[$communauteId] = $surcharges;
    }
}
