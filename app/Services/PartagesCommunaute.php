<?php

namespace App\Services;

use App\Enums\VisibiliteCarnet;
use App\Enums\VisibiliteNote;
use App\Models\CarnetLecture;
use App\Models\Citation;
use App\Models\NoteLecture;

/**
 * Quand un membre quitte une communauté ou en est exclu, ce qu'il y avait
 * partagé redevient privé : rien ne reste exposé à une communauté dont il ne
 * fait plus partie (les lectures vérifient aussi l'adhésion de l'auteur).
 */
class PartagesCommunaute
{
    public function rendrePrives(string $userId, string $communauteId): void
    {
        CarnetLecture::withTrashed()
            ->where('user_id', $userId)
            ->where('communaute_id', $communauteId)
            ->update(['communaute_id' => null, 'visibilite' => VisibiliteCarnet::Prive->value, 'updated_at' => now()]);

        foreach ([NoteLecture::class, Citation::class] as $modele) {
            $modele::withTrashed()
                ->where('user_id', $userId)
                ->where('communaute_id', $communauteId)
                ->update([
                    'communaute_id' => null,
                    'visibilite' => VisibiliteNote::Privee->value,
                    'partagee_le' => null,
                    'updated_at' => now(),
                ]);
        }
    }
}
