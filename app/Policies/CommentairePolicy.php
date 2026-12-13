<?php

namespace App\Policies;

use App\Models\Commentaire;
use App\Models\User;
use App\Support\Interactions\EspaceCourant;

class CommentairePolicy
{
    public function __construct(private readonly EspaceCourant $espace) {}

    public function modifier(User $utilisateur, Commentaire $commentaire): bool
    {
        return $this->espace->ecritureAutorisee()
            && $this->estAuteur($utilisateur, $commentaire)
            && ! $commentaire->estMasque();
    }

    public function supprimer(User $utilisateur, Commentaire $commentaire): bool
    {
        return $this->espace->ecritureAutorisee()
            && ($this->estAuteur($utilisateur, $commentaire) || $this->espace->peutModererCommentaires());
    }

    public function moderer(User $utilisateur): bool
    {
        return $this->espace->ecritureAutorisee() && $this->espace->peutModererCommentaires();
    }

    public function interagir(User $utilisateur, Commentaire $commentaire): bool
    {
        return $this->espace->ecritureAutorisee() && ! $commentaire->estMasque();
    }

    public function signaler(User $utilisateur, Commentaire $commentaire): bool
    {
        return $this->interagir($utilisateur, $commentaire) && ! $this->estAuteur($utilisateur, $commentaire);
    }

    private function estAuteur(User $utilisateur, Commentaire $commentaire): bool
    {
        return $commentaire->user_id === $utilisateur->getAuthIdentifier();
    }
}
