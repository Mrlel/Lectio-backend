<?php

namespace App\Policies;

use App\Enums\VisibiliteNote;
use App\Models\Citation;
use App\Models\NoteLecture;
use App\Models\User;
use App\Policies\Concerns\LectureCommunautaire;

/**
 * Notes et citations : l'auteur seul les modifie. Lecture par l'auteur, par
 * les membres de la communauté si elles y sont partagées, par tout
 * utilisateur connecté si elles sont publiques. Le super administrateur n'a
 * aucun accès implicite à une note privée.
 */
class ContenuPartageablePolicy
{
    use LectureCommunautaire;

    public function voir(User $utilisateur, NoteLecture|Citation $contenu): bool
    {
        return match ($contenu->visibilite) {
            VisibiliteNote::Privee => $contenu->user_id === $utilisateur->id,
            VisibiliteNote::Publique => true,
            VisibiliteNote::Communaute => $contenu->user_id === $utilisateur->id
                || $this->lisibleDansCommunaute($utilisateur, $contenu->auteur, $contenu->communaute),
        };
    }

    public function modifier(User $utilisateur, NoteLecture|Citation $contenu): bool
    {
        return $contenu->user_id === $utilisateur->id;
    }
}
