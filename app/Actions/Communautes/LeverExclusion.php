<?php

namespace App\Actions\Communautes;

use App\Enums\StatutMembre;
use App\Models\MembreCommunaute;
use App\Services\Journaliseur;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Lève l'exclusion d'un ancien membre : la trace d'exclusion est retirée et
 * il peut de nouveau rejoindre la communauté (invitation ou demande). Il
 * n'est pas réintégré d'office.
 */
class LeverExclusion
{
    public function __construct(private readonly Journaliseur $journal) {}

    public function executer(MembreCommunaute $acteur, MembreCommunaute $exclu): void
    {
        DB::transaction(function () use ($acteur, $exclu) {
            $exclu = MembreCommunaute::query()->lockForUpdate()->findOrFail($exclu->id);

            if ($exclu->statut !== StatutMembre::Exclu) {
                throw new ConflictHttpException('Ce membre n’est pas exclu.');
            }

            $exclu->delete();
            $this->journal->enregistrer('membre.exclusion_levee', $exclu, ['utilisateur_id' => $exclu->user_id], $acteur->communaute_id);
        });
    }
}
