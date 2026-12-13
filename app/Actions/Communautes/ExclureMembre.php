<?php

namespace App\Actions\Communautes;

use App\Enums\StatutMembre;
use App\Models\Communaute;
use App\Models\MembreCommunaute;
use App\Services\Journaliseur;
use App\Services\Notifications\Notifieur;
use App\Services\PartagesCommunaute;
use Illuminate\Support\Facades\DB;

/**
 * Exclut un membre : il perd immédiatement l'accès (même avec une session
 * ouverte, l'appartenance étant revérifiée à chaque requête) et ne peut plus
 * demander à revenir.
 */
class ExclureMembre
{
    public function __construct(
        private readonly Journaliseur $journal,
        private readonly PartagesCommunaute $partages,
        private readonly Notifieur $notifieur,
    ) {}

    public function executer(MembreCommunaute $acteur, MembreCommunaute $cible, ?string $motif): void
    {
        DB::transaction(function () use ($acteur, $cible, $motif) {
            $cible = MembreCommunaute::sansCloisonnement()->lockForUpdate()->findOrFail($cible->id);

            if (! $cible->estActif()) {
                return;
            }

            $cible->forceFill([
                'statut' => StatutMembre::Exclu,
                'exclu_le' => now(),
                'exclu_par_id' => $acteur->user_id,
                'motif_exclusion' => $motif,
            ])->save();

            Communaute::query()->whereKey($cible->communaute_id)->where('nombre_membres', '>', 0)->decrement('nombre_membres');
            $this->partages->rendrePrives($cible->user_id, $cible->communaute_id);
            $this->notifieur->purgerCommunaute($cible->user_id, $cible->communaute_id);

            $this->journal->enregistrer('membre.exclu', $cible, [], $cible->communaute_id);
        });
    }
}
