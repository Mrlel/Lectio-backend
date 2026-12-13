<?php

namespace App\Enums;

use Carbon\CarbonImmutable;

/** Période d'un objectif ou d'une statistique (semaine ISO : lundi → dimanche). */
enum PeriodeObjectif: string
{
    case Jour = 'jour';
    case Semaine = 'semaine';
    case Mois = 'mois';
    case Annee = 'annee';

    /**
     * Premier et dernier jour de la période qui contient `$jour`.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function bornes(CarbonImmutable $jour): array
    {
        $jour = $jour->startOfDay();

        return match ($this) {
            self::Jour => [$jour, $jour],
            self::Semaine => [$jour->startOfWeek(CarbonImmutable::MONDAY), $jour->endOfWeek(CarbonImmutable::SUNDAY)->startOfDay()],
            self::Mois => [$jour->startOfMonth(), $jour->endOfMonth()->startOfDay()],
            self::Annee => [$jour->startOfYear(), $jour->endOfYear()->startOfDay()],
        };
    }

    /** Un jour de la période précédente. */
    public function precedente(CarbonImmutable $jour): CarbonImmutable
    {
        return $this->bornes($jour)[0]->subDay();
    }
}
