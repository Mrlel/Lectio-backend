<?php

namespace App\Policies;

use App\Enums\PermissionCommunaute;
use App\Models\Communaute;
use App\Models\MembreCommunaute;
use App\Models\User;
use App\Services\AutorisationsCommunaute;
use App\Support\Tenancy\CommunauteCourante;

/**
 * Autorisations sur une communauté. S'appuie sur l'adhésion vérifiée par le
 * middleware ResoudreCommunaute (communauté active) : en dehors de ce contexte,
 * toute action communautaire est refusée.
 */
class CommunautePolicy
{
    public function __construct(
        private readonly CommunauteCourante $contexte,
        private readonly AutorisationsCommunaute $autorisations,
    ) {}

    public function modifier(User $utilisateur, Communaute $communaute): bool
    {
        return $this->peut($utilisateur, $communaute, PermissionCommunaute::ModifierCommunaute);
    }

    public function voirMembres(User $utilisateur, Communaute $communaute): bool
    {
        return $this->peut($utilisateur, $communaute, PermissionCommunaute::VoirMembres);
    }

    public function consulterJournal(User $utilisateur, Communaute $communaute): bool
    {
        return $this->peut($utilisateur, $communaute, PermissionCommunaute::ConsulterJournal);
    }

    /** Créer et révoquer des invitations (permission, ou réglage « les membres peuvent inviter »). */
    public function inviter(User $utilisateur, Communaute $communaute): bool
    {
        $membre = $this->membre($utilisateur, $communaute);

        return $membre !== null && $membre->estActif() && (
            $this->autorisations->peut($membre, PermissionCommunaute::InviterMembres)
            || $communaute->parametres?->membres_peuvent_inviter === true
        );
    }

    public function gererDemandes(User $utilisateur, Communaute $communaute): bool
    {
        return $this->peut($utilisateur, $communaute, PermissionCommunaute::GererDemandes);
    }

    /** Voir les membres exclus et lever une exclusion. */
    public function gererExclusions(User $utilisateur, Communaute $communaute): bool
    {
        return $this->peut($utilisateur, $communaute, PermissionCommunaute::ExclureMembres);
    }

    /** Fermer, rouvrir, supprimer, transférer, configurer les permissions. */
    public function administrer(User $utilisateur, Communaute $communaute): bool
    {
        return $this->membre($utilisateur, $communaute)?->estProprietaire() === true;
    }

    private function peut(User $utilisateur, Communaute $communaute, PermissionCommunaute $permission): bool
    {
        $membre = $this->membre($utilisateur, $communaute);

        return $membre !== null && $this->autorisations->peut($membre, $permission);
    }

    /** Adhésion de l'utilisateur, uniquement si elle correspond à la communauté active. */
    private function membre(User $utilisateur, Communaute $communaute): ?MembreCommunaute
    {
        $membre = $this->contexte->membre();

        if ($membre === null
            || $this->contexte->id() !== $communaute->id
            || $membre->user_id !== $utilisateur->getAuthIdentifier()) {
            return null;
        }

        return $membre;
    }
}
