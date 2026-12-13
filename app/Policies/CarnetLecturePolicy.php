<?php

namespace App\Policies;

use App\Enums\VisibiliteCarnet;
use App\Models\CarnetLecture;
use App\Models\User;
use App\Policies\Concerns\LectureCommunautaire;

/**
 * Un carnet est lisible par son auteur, et — s'il est partagé — par les
 * membres actifs de la communauté tant que l'auteur en est lui-même membre et
 * que la communauté est active (fermée : son seul propriétaire la consulte,
 * comme le reste de l'espace). Seul l'auteur le modifie. Le super
 * administrateur n'a aucun accès implicite aux carnets (données personnelles).
 */
class CarnetLecturePolicy
{
    use LectureCommunautaire;

    public function voir(User $utilisateur, CarnetLecture $carnet): bool
    {
        if ($carnet->user_id === $utilisateur->id) {
            return true;
        }

        if ($carnet->visibilite !== VisibiliteCarnet::Communaute || $carnet->communaute_id === null) {
            return false;
        }

        return $this->lisibleDansCommunaute($utilisateur, $carnet->auteur, $carnet->communaute);
    }

    public function modifier(User $utilisateur, CarnetLecture $carnet): bool
    {
        return $carnet->user_id === $utilisateur->id;
    }
}
