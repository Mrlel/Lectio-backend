<?php

namespace App\Services\Objectifs;

use App\Enums\TypeObjectif;
use App\Models\LivreBibliotheque;
use App\Models\MotVocabulaire;
use App\Models\SeanceLecture;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Tient les objectifs à jour quand les données qu'ils mesurent changent,
 * pour que `atteint_le` date vraiment la réussite. (La lecture recalcule
 * de toute façon : une suppression en cascade sans événement reste juste.)
 */
class SuiviObjectifs
{
    public static function brancher(): void
    {
        $seance = function (SeanceLecture $seance) {
            self::recalculer($seance->user_id, [TypeObjectif::Pages, TypeObjectif::Minutes, TypeObjectif::Seances], [
                $seance->date_lecture,
                $seance->getOriginal('date_lecture'),
            ]);
        };
        SeanceLecture::saved($seance);
        SeanceLecture::deleted($seance);

        $livre = function (LivreBibliotheque $entree) {
            if ($entree->exists && ! $entree->wasChanged(['statut', 'termine_le']) && ! $entree->wasRecentlyCreated) {
                return;
            }
            self::recalculer($entree->user_id, [TypeObjectif::Livres], [
                $entree->termine_le,
                $entree->getOriginal('termine_le'),
            ]);
        };
        LivreBibliotheque::saved($livre);
        LivreBibliotheque::deleted($livre);

        $mot = fn (MotVocabulaire $mot) => self::recalculer($mot->user_id, [TypeObjectif::Mots], [$mot->created_at]);
        MotVocabulaire::created($mot);
        MotVocabulaire::deleted($mot);
        MotVocabulaire::restored($mot);
    }

    /**
     * @param  list<TypeObjectif>  $types
     * @param  list<mixed>  $jours
     */
    private static function recalculer(string $userId, array $types, array $jours): void
    {
        $jours = array_map(
            fn ($jour) => $jour instanceof DateTimeInterface || is_string($jour) ? CarbonImmutable::parse($jour)->startOfDay() : null,
            $jours,
        );

        app(CalculObjectifs::class)->apresChangement($userId, $types, array_values(array_unique(array_filter($jours), SORT_REGULAR)));
    }
}
