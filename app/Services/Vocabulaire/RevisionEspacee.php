<?php

namespace App\Services\Vocabulaire;

use App\Enums\StatutMot;
use App\Models\MotVocabulaire;
use Illuminate\Support\Carbon;

/**
 * Répétition espacée, variante de SM-2 adaptée au vocabulaire.
 *
 * Qualité de 0 à 5 ; réussite à partir de 3.
 * - Réussite : intervalle 1 jour, puis 3 jours, puis intervalle × facteur de
 *   facilité (plafonné à un an) ; niveau de maîtrise +1.
 * - Échec : le mot revient dans 10 minutes, intervalle remis à zéro ;
 *   niveau −1.
 * - Facteur de facilité selon SM-2, borné entre 1,3 et 3.
 * - Niveau 5 : mot « maîtrisé » (date conservée) ; en deçà, « en
 *   apprentissage » (la date de maîtrise est effacée si le mot régresse).
 */
final class RevisionEspacee
{
    public const SEUIL_REUSSITE = 3;

    public const NIVEAU_MAITRISE = 5;

    /**
     * Applique une révision au mot (sans l'enregistrer).
     *
     * @return array{reussie: bool, niveau_avant: int, niveau_apres: int}
     */
    public function appliquer(MotVocabulaire $mot, int $qualite, Carbon $maintenant): array
    {
        $qualite = max(0, min(5, $qualite));
        $reussie = $qualite >= self::SEUIL_REUSSITE;
        $niveauAvant = $mot->niveau_maitrise;
        $ecart = 5 - $qualite;

        $mot->facteur_facilite = round(max(1.3, min(3.0,
            $mot->facteur_facilite + (0.1 - $ecart * (0.08 + $ecart * 0.02)),
        )), 2);

        if ($reussie) {
            $mot->intervalle_jours = match ($mot->intervalle_jours) {
                0 => 1,
                1 => 3,
                default => (int) min(365, ceil($mot->intervalle_jours * $mot->facteur_facilite)),
            };
            $mot->niveau_maitrise = min(self::NIVEAU_MAITRISE, $niveauAvant + 1);
            $mot->prochaine_revision_le = $maintenant->copy()->addDays($mot->intervalle_jours);
        } else {
            $mot->intervalle_jours = 0;
            $mot->niveau_maitrise = max(0, $niveauAvant - 1);
            $mot->prochaine_revision_le = $maintenant->copy()->addMinutes(10);
        }

        $mot->nombre_revisions++;

        if ($mot->niveau_maitrise >= self::NIVEAU_MAITRISE) {
            $mot->statut = StatutMot::Maitrise;
            $mot->maitrise_le ??= $maintenant;
        } else {
            $mot->statut = StatutMot::EnApprentissage;
            $mot->maitrise_le = null;
        }

        return ['reussie' => $reussie, 'niveau_avant' => $niveauAvant, 'niveau_apres' => $mot->niveau_maitrise];
    }
}
