<?php

namespace App\Actions\Communautes;

use App\Enums\StatutCommunaute;
use App\Models\Communaute;
use App\Services\Journaliseur;

/**
 * Ferme ou rouvre une communauté (décision du propriétaire). Une communauté
 * fermée n'est plus accessible qu'à son propriétaire et disparaît de la découverte.
 */
class ChangerStatutCommunaute
{
    public function __construct(private readonly Journaliseur $journal) {}

    public function fermer(Communaute $communaute): Communaute
    {
        $communaute->forceFill(['statut' => StatutCommunaute::Fermee, 'fermee_le' => now()])->save();
        $this->journal->enregistrer('communaute.fermee', $communaute, [], $communaute->id);

        return $communaute;
    }

    public function rouvrir(Communaute $communaute): Communaute
    {
        $communaute->forceFill(['statut' => StatutCommunaute::Active, 'fermee_le' => null])->save();
        $this->journal->enregistrer('communaute.rouverte', $communaute, [], $communaute->id);

        return $communaute;
    }
}
