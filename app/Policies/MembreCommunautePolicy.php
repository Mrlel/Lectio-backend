<?php

namespace App\Policies;

use App\Enums\PermissionCommunaute;
use App\Models\MembreCommunaute;
use App\Models\User;
use App\Services\AutorisationsCommunaute;
use App\Support\Tenancy\CommunauteCourante;

/**
 * Actions sur un membre : changement de rôle et exclusion.
 *
 * Règle hiérarchique : l'acteur doit avoir la permission ET un rôle strictement
 * supérieur à celui de la cible ; on n'agit jamais sur soi-même.
 */
class MembreCommunautePolicy
{
    public function __construct(
        private readonly CommunauteCourante $contexte,
        private readonly AutorisationsCommunaute $autorisations,
    ) {}

    public function changerRole(User $utilisateur, MembreCommunaute $cible): bool
    {
        return $this->peutAgirSur($utilisateur, $cible, PermissionCommunaute::AttribuerRoles);
    }

    public function exclure(User $utilisateur, MembreCommunaute $cible): bool
    {
        return $this->peutAgirSur($utilisateur, $cible, PermissionCommunaute::ExclureMembres);
    }

    private function peutAgirSur(User $utilisateur, MembreCommunaute $cible, PermissionCommunaute $permission): bool
    {
        $acteur = $this->contexte->membre();

        if ($acteur === null
            || $acteur->user_id !== $utilisateur->getAuthIdentifier()
            || $acteur->communaute_id !== $cible->communaute_id
            || $acteur->id === $cible->id
            || ! $cible->estActif()) {
            return false;
        }

        return $this->autorisations->peut($acteur, $permission)
            && $acteur->roleCommunaute()->estSuperieurA($cible->roleCommunaute());
    }
}
