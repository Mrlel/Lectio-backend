<?php

namespace App\Actions\Bibliotheque;

use App\Models\LivreBibliotheque;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Retire un livre de la bibliothèque personnelle. Une fiche créée par
 * l'utilisateur et présente dans aucune autre bibliothèque est retirée du
 * catalogue (suppression logique) pour ne pas l'encombrer. Les notes et
 * citations sur ce livre sont conservées (elles restent dans « Mes notes »).
 */
class RetirerLivre
{
    public function executer(User $utilisateur, LivreBibliotheque $entree): void
    {
        DB::transaction(function () use ($utilisateur, $entree) {
            $livre = $entree->livre;
            $entree->delete();

            if ($livre->cree_par_id === $utilisateur->id && ! $livre->trashed() && ! $livre->entreesBibliotheque()->exists()) {
                $livre->delete();
            }
        });
    }
}
