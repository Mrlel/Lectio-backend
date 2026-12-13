<?php

namespace App\Console\Commands;

use App\Enums\PeriodeObjectif;
use App\Enums\TypeNotification;
use App\Models\ObjectifLecture;
use App\Services\Notifications\Notifieur;
use App\Services\Objectifs\CalculObjectifs;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Throwable;

/**
 * Rappels d'objectifs (lancée chaque heure par le planificateur) : à l'heure
 * choisie dans le fuseau du lecteur, un rappel pour chaque objectif « à
 * rappeler » qui prend du retard. Au plus un rappel par objectif et par période.
 */
class EnvoyerRappelsObjectifs extends Command
{
    protected $signature = 'lectio:rappels-objectifs';

    protected $description = 'Envoie les rappels des objectifs de lecture en retard';

    /** Part de la période écoulée avant de juger un retard (sauf objectif quotidien). */
    private const PART_ECOULEE = 0.4;

    public function handle(CalculObjectifs $calcul, Notifieur $notifieur): int
    {
        $heure = (int) config('lectio.rappels.heure');
        $envoyes = 0;

        ObjectifLecture::query()
            ->with('utilisateur')
            ->where('actif', true)
            ->where('rappel_actif', true)
            ->where(fn ($requete) => $requete->whereNull('date_fin')->orWhere('date_fin', '>=', today()->toDateString()))
            ->chunkById(200, function (Collection $objectifs) use ($calcul, $notifieur, $heure, &$envoyes) {
                foreach ($objectifs as $objectif) {
                    if ($this->heureLocale($objectif) === $heure && $this->rappeler($objectif, $calcul, $notifieur)) {
                        $envoyes++;
                    }
                }
            });

        $this->info("{$envoyes} rappel(s) envoyé(s).");

        return self::SUCCESS;
    }

    private function heureLocale(ObjectifLecture $objectif): ?int
    {
        try {
            return (int) now($objectif->utilisateur->fuseau_horaire ?: config('app.timezone'))->format('G');
        } catch (Throwable) {
            return null; // Fuseau illisible : pas de rappel plutôt qu'un rappel à 3 h du matin.
        }
    }

    private function rappeler(ObjectifLecture $objectif, CalculObjectifs $calcul, Notifieur $notifieur): bool
    {
        $periode = $calcul->courante($objectif);
        if ($periode->estAtteinte()) {
            return false;
        }

        $debut = CarbonImmutable::parse($periode->debut_periode);
        $total = (int) $debut->diffInDays(CarbonImmutable::parse($periode->fin_periode)) + 1;
        $ecoules = (int) $debut->diffInDays(CarbonImmutable::today()) + 1;
        $attendu = (int) ceil($periode->valeur_cible * $ecoules / $total);

        $enRetard = $objectif->periode === PeriodeObjectif::Jour
            || ($ecoules / $total >= self::PART_ECOULEE && $periode->valeur_atteinte < $attendu);
        $cle = "rappel:{$objectif->id}:{$debut->toDateString()}";

        if (! $enRetard || $notifieur->dejaEnvoyee($objectif->user_id, $cle)) {
            return false;
        }

        $notifieur->envoyer($objectif->user_id, TypeNotification::RappelObjectif, [
            'communaute_id' => null,
            'objectif_id' => $objectif->id,
            'type' => $objectif->type->value,
            'periode' => $objectif->periode->value,
            'valeur' => $periode->valeur_atteinte,
            'cible' => $periode->valeur_cible,
            'reste' => max(0, $periode->valeur_cible - $periode->valeur_atteinte),
            'jours_restants' => max(0, $total - $ecoules),
        ], $cle);

        return true;
    }
}
