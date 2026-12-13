<?php

namespace App\Policies;

use App\Enums\PermissionCommunaute;
use App\Enums\StatutPublication;
use App\Models\Publication;
use App\Models\User;
use App\Support\Interactions\EspaceCourant;

/**
 * Le cloisonnement (scope mixte + liaison imbriquée) garantit déjà que la
 * publication appartient à l'espace courant ; la policy décide du reste.
 */
class PublicationPolicy
{
    public function __construct(private readonly EspaceCourant $espace) {}

    public function voir(User $utilisateur, Publication $publication): bool
    {
        return $publication->statut === StatutPublication::Publiee
            || $this->estAuteur($utilisateur, $publication)
            || $this->espace->peutModererPublications();
    }

    public function creer(User $utilisateur): bool
    {
        return $this->espace->ecritureAutorisee()
            && ($this->espace->estPublic() || $this->espace->peut(PermissionCommunaute::Publier));
    }

    public function modifier(User $utilisateur, Publication $publication): bool
    {
        return $this->espace->ecritureAutorisee()
            && $this->estAuteur($utilisateur, $publication)
            && $publication->statut !== StatutPublication::Masquee;
    }

    public function supprimer(User $utilisateur, Publication $publication): bool
    {
        return $this->espace->ecritureAutorisee()
            && ($this->estAuteur($utilisateur, $publication) || $this->espace->peutModererPublications());
    }

    public function moderer(User $utilisateur): bool
    {
        return $this->espace->ecritureAutorisee() && $this->espace->peutModererPublications();
    }

    public function epingler(User $utilisateur): bool
    {
        return $this->espace->ecritureAutorisee() && $this->espace->peut(PermissionCommunaute::EpinglerPublications);
    }

    /** Commenter, réagir, mettre en favori : seulement une publication publiée. */
    public function interagir(User $utilisateur, Publication $publication): bool
    {
        return $this->espace->ecritureAutorisee() && $publication->statut === StatutPublication::Publiee;
    }

    public function signaler(User $utilisateur, Publication $publication): bool
    {
        return $this->interagir($utilisateur, $publication) && ! $this->estAuteur($utilisateur, $publication);
    }

    public function traiterSignalements(User $utilisateur): bool
    {
        return $this->espace->ecritureAutorisee() && $this->espace->peut(PermissionCommunaute::TraiterSignalements);
    }

    private function estAuteur(User $utilisateur, Publication $publication): bool
    {
        return $publication->user_id === $utilisateur->getAuthIdentifier();
    }
}
