<?php

namespace App\Actions\Communautes;

use App\Enums\RoleCommunaute;
use App\Enums\StatutDemande;
use App\Enums\StatutMembre;
use App\Models\Communaute;
use App\Models\DemandeAdhesion;
use App\Models\MembreCommunaute;
use App\Models\Role;
use App\Models\User;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Fait entrer un utilisateur dans une communauté avec le rôle « membre ».
 * À appeler dans une transaction. Sans effet s'il en est déjà membre ;
 * refusé s'il en a été exclu (l'exclusion doit d'abord être levée).
 *
 * @return array{0: MembreCommunaute, 1: bool} l'adhésion et « nouvelle adhésion ? »
 */
class AjouterMembre
{
    /**
     * @return array{0: MembreCommunaute, 1: bool}
     */
    public function executer(Communaute $communaute, User $utilisateur, ?string $invitePar = null): array
    {
        $existante = MembreCommunaute::sansCloisonnement()
            ->where('communaute_id', $communaute->id)
            ->where('user_id', $utilisateur->id)
            ->lockForUpdate()
            ->first();

        if ($existante !== null) {
            if ($existante->statut === StatutMembre::Exclu) {
                throw new AccessDeniedHttpException('Vous ne pouvez pas rejoindre cette communauté.');
            }

            return [$existante, false];
        }

        $membre = new MembreCommunaute;
        $membre->forceFill([
            'communaute_id' => $communaute->id,
            'user_id' => $utilisateur->id,
            'role_id' => Role::idPour(RoleCommunaute::Membre),
            'statut' => StatutMembre::Actif,
            'rejoint_le' => now(),
            'invite_par_id' => $invitePar,
        ])->save();

        Communaute::query()->whereKey($communaute->id)->increment('nombre_membres');

        // Une demande encore en attente devient sans objet.
        DemandeAdhesion::sansCloisonnement()
            ->where('communaute_id', $communaute->id)
            ->where('user_id', $utilisateur->id)
            ->where('statut', StatutDemande::EnAttente)
            ->update(['statut' => StatutDemande::Annulee, 'updated_at' => now()]);

        return [$membre, true];
    }
}
