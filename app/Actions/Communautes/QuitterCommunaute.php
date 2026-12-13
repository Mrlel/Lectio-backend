<?php

namespace App\Actions\Communautes;

use App\Models\Communaute;
use App\Models\MembreCommunaute;
use App\Services\Journaliseur;
use App\Services\Notifications\Notifieur;
use App\Services\PartagesCommunaute;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Permet à un membre de quitter une communauté. Le propriétaire doit d'abord
 * transférer la propriété (une communauté a toujours exactement un propriétaire).
 */
class QuitterCommunaute
{
    public function __construct(
        private readonly Journaliseur $journal,
        private readonly PartagesCommunaute $partages,
        private readonly Notifieur $notifieur,
    ) {}

    public function executer(MembreCommunaute $membre): void
    {
        if ($membre->estProprietaire()) {
            throw ValidationException::withMessages([
                'communaute' => 'Transférez la propriété à un autre membre avant de quitter la communauté.',
            ]);
        }

        DB::transaction(function () use ($membre) {
            $communauteId = $membre->communaute_id;

            $membre->delete();
            $this->partages->rendrePrives($membre->user_id, $communauteId);
            $this->notifieur->purgerCommunaute($membre->user_id, $membre->communaute_id);
            Communaute::query()->whereKey($communauteId)->where('nombre_membres', '>', 0)->decrement('nombre_membres');

            $this->journal->enregistrer('membre.depart', $membre, [], $communauteId);
        });
    }
}
