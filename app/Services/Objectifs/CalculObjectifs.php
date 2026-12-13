<?php

namespace App\Services\Objectifs;

use App\Enums\StatutLecture;
use App\Enums\TypeObjectif;
use App\Models\LivreBibliotheque;
use App\Models\MotVocabulaire;
use App\Models\ObjectifLecture;
use App\Models\ProgressionObjectif;
use App\Models\SeanceLecture;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Calcule la progression des objectifs à partir des données réelles.
 * Idempotent : recalculer une période donne toujours le même résultat.
 */
class CalculObjectifs
{
    /** Nombre de périodes passées affichées dans l'historique. */
    public const HISTORIQUE = 12;

    /** Mesure brute d'un type sur un intervalle de jours (bornes incluses). */
    public function mesurer(string $userId, TypeObjectif $type, CarbonImmutable $debut, CarbonImmutable $fin): int
    {
        $seances = fn () => SeanceLecture::query()
            ->where('user_id', $userId)
            ->whereBetween('date_lecture', [$debut->toDateString(), $fin->toDateString()]);

        return (int) match ($type) {
            TypeObjectif::Pages => $seances()->sum('pages_lues'),
            TypeObjectif::Minutes => $seances()->sum('duree_minutes'),
            TypeObjectif::Seances => $seances()->count(),
            TypeObjectif::Livres => LivreBibliotheque::query()
                ->where('user_id', $userId)
                ->where('statut', StatutLecture::Termine)
                ->whereBetween('termine_le', [$debut->toDateString(), $fin->toDateString()])
                ->count(),
            TypeObjectif::Mots => MotVocabulaire::query()
                ->where('user_id', $userId)
                ->whereBetween('created_at', [$debut->startOfDay(), $fin->endOfDay()])
                ->count(),
        };
    }

    /** Jour de référence de la période « en cours » d'un objectif. */
    public function jourCourant(ObjectifLecture $objectif): CarbonImmutable
    {
        $aujourdhui = CarbonImmutable::today();

        return $objectif->date_fin !== null && $objectif->date_fin->lt($aujourdhui)
            ? CarbonImmutable::parse($objectif->date_fin)
            : $aujourdhui;
    }

    /** Recalcule (et enregistre) la période qui contient `$jour`. */
    public function calculer(ObjectifLecture $objectif, CarbonImmutable $jour): ProgressionObjectif
    {
        [$debut, $fin] = $objectif->periode->bornes($jour);
        $valeur = $this->mesurer($objectif->user_id, $objectif->type, $debut, $fin);

        $progression = $objectif->progressions()->firstOrNew(['debut_periode' => $debut->toDateString()]);
        $progression->fin_periode = Carbon::instance($fin);
        $progression->valeur_atteinte = $valeur;
        // Une période close garde la cible de son époque ; la période en cours suit l'objectif.
        if (! $progression->exists || $fin->gte(CarbonImmutable::today())) {
            $progression->valeur_cible = $objectif->valeur_cible;
        }
        $progression->calcule_le = now();

        if ($valeur < $progression->valeur_cible) {
            $progression->atteint_le = null;
        } elseif ($progression->atteint_le === null) {
            // Rattrapage d'une période passée : on date la réussite de sa fin.
            $finJournee = $fin->endOfDay();
            $progression->atteint_le = $finJournee->lt(now()) ? Carbon::instance($finJournee) : now();
        }

        $progression->save();

        return $progression;
    }

    /** Progression de la période en cours. */
    public function courante(ObjectifLecture $objectif): ProgressionObjectif
    {
        $progression = $this->calculer($objectif, $this->jourCourant($objectif));
        $objectif->setRelation('courante', $progression);

        return $progression;
    }

    /**
     * Les dernières périodes, de la plus récente à la plus ancienne,
     * sans remonter avant la création de l'objectif.
     *
     * @return Collection<int, ProgressionObjectif>
     */
    public function historique(ObjectifLecture $objectif, int $nombre = self::HISTORIQUE): Collection
    {
        $debutObjectif = $objectif->periode->bornes(CarbonImmutable::parse($objectif->date_debut))[0];
        $jour = $this->jourCourant($objectif);
        $periodes = collect();

        while ($periodes->count() < $nombre && $objectif->periode->bornes($jour)[0]->gte($debutObjectif)) {
            $periodes->push($this->calculer($objectif, $jour));
            $jour = $objectif->periode->precedente($jour);
        }

        return $periodes;
    }

    /**
     * Après un changement de données (séance, livre terminé, mot ajouté) :
     * recalcule, pour les objectifs actifs concernés, les périodes des jours touchés.
     *
     * @param  list<TypeObjectif>  $types
     * @param  list<CarbonImmutable|null>  $jours
     */
    public function apresChangement(string $userId, array $types, array $jours): void
    {
        $jours = array_values(array_filter($jours));
        if ($jours === []) {
            return;
        }

        ObjectifLecture::query()
            ->where('user_id', $userId)
            ->where('actif', true)
            ->whereIn('type', $types)
            ->get()
            ->each(function (ObjectifLecture $objectif) use ($jours) {
                $debutObjectif = $objectif->periode->bornes(CarbonImmutable::parse($objectif->date_debut))[0];
                foreach ($jours as $jour) {
                    if ($jour->gte($debutObjectif) && ($objectif->date_fin === null || $jour->lte($objectif->date_fin))) {
                        $this->calculer($objectif, $jour);
                    }
                }
            });
    }
}
