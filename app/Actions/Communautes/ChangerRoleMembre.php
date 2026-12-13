<?php

namespace App\Actions\Communautes;

use App\Enums\RoleCommunaute;
use App\Models\MembreCommunaute;
use App\Models\Role;
use App\Services\Journaliseur;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Attribue un nouveau rôle à un membre. L'autorisation d'agir sur la cible est
 * vérifiée par la policy ; cette action vérifie en plus que le rôle attribué
 * reste strictement inférieur à celui de l'acteur (jamais propriétaire).
 */
class ChangerRoleMembre
{
    public function __construct(private readonly Journaliseur $journal) {}

    public function executer(MembreCommunaute $acteur, MembreCommunaute $cible, RoleCommunaute $nouveauRole): MembreCommunaute
    {
        if ($nouveauRole === RoleCommunaute::Proprietaire || ! $acteur->roleCommunaute()->estSuperieurA($nouveauRole)) {
            throw new AuthorizationException('Vous ne pouvez pas attribuer ce rôle.');
        }

        return DB::transaction(function () use ($cible, $nouveauRole) {
            $ancienRole = $cible->roleCommunaute();

            $cible->forceFill(['role_id' => Role::idPour($nouveauRole)])->save();
            $cible->load('role');

            $this->journal->enregistrer('membre.role_modifie', $cible, [
                'ancien_role' => $ancienRole->value,
                'nouveau_role' => $nouveauRole->value,
            ], $cible->communaute_id);

            return $cible;
        });
    }
}
