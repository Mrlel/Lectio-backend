<?php

namespace App\Policies\Concerns;

use App\Enums\StatutCommunaute;
use App\Models\Communaute;
use App\Models\User;

/**
 * Règle commune aux contenus partagés avec une communauté : lecteur et
 * auteur membres actifs, communauté active (fermée : son seul propriétaire).
 */
trait LectureCommunautaire
{
    protected function lisibleDansCommunaute(User $lecteur, User $auteur, ?Communaute $communaute): bool
    {
        return $communaute !== null
            && ($communaute->statut === StatutCommunaute::Active || $communaute->proprietaire_id === $lecteur->id)
            && $lecteur->estMembreActifDe($communaute->id)
            && $auteur->estMembreActifDe($communaute->id);
    }
}
