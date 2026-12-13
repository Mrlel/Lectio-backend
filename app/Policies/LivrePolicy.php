<?php

namespace App\Policies;

use App\Models\Livre;
use App\Models\User;

/**
 * La fiche d'un livre est partagée par toutes les bibliothèques qui le
 * contiennent : son créateur peut la corriger tant que personne d'autre ne l'a
 * ajoutée ; ensuite, seul le super administrateur la modifie.
 */
class LivrePolicy
{
    public function modifier(User $utilisateur, Livre $livre): bool
    {
        if ($utilisateur->estSuperAdmin() && ! $utilisateur->estSuspendu()) {
            return true;
        }

        return $livre->cree_par_id === $utilisateur->id && ! $livre->estPartageAvecDAutres($utilisateur);
    }
}
