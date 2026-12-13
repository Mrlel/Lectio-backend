<?php

namespace App\Actions\Seances;

use App\Enums\StatutLecture;
use App\Models\CarnetLecture;
use App\Models\LivreBibliotheque;
use App\Models\SeanceLecture;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Enregistre une séance (création ou modification), en déduit les valeurs
 * cohérentes, puis met à jour le suivi du livre, le tout dans une transaction :
 *  - pages lues = page de fin − page de début lorsque les deux sont connues ;
 *  - durée = écart entre les heures de début et de fin (passage de minuit compris) ;
 *  - le livre progresse (page actuelle, dernière lecture) et passe « en cours »
 *    s'il était à lire, en pause ou abandonné ; « livre_termine » le clôt.
 * La suppression d'une séance ne fait pas reculer le suivi (il reste modifiable).
 */
class EnregistrerSeance
{
    /**
     * @param  array<string, mixed>  $donnees
     */
    public function creer(User $utilisateur, CarnetLecture $carnet, array $donnees): SeanceLecture
    {
        return DB::transaction(function () use ($utilisateur, $carnet, $donnees) {
            $seance = new SeanceLecture;
            $seance->forceFill(['user_id' => $utilisateur->id, 'carnet_lecture_id' => $carnet->id]);

            return $this->enregistrer($seance, $donnees);
        });
    }

    /**
     * @param  array<string, mixed>  $donnees
     */
    public function modifier(SeanceLecture $seance, array $donnees): SeanceLecture
    {
        return DB::transaction(fn () => $this->enregistrer($seance, $donnees));
    }

    /**
     * @param  array<string, mixed>  $donnees
     */
    private function enregistrer(SeanceLecture $seance, array $donnees): SeanceLecture
    {
        $seance->fill(Arr::only($donnees, SeanceLecture::CHAMPS));
        $seance->forceFill(Arr::only($donnees, ['livre_bibliotheque_id', 'carnet_lecture_id']));

        $entree = LivreBibliotheque::query()->with('livre')
            ->where('user_id', $seance->user_id)
            ->lockForUpdate()
            ->findOrFail($seance->livre_bibliotheque_id);

        $this->deduirePages($seance, $entree);
        $this->deduireDuree($seance);
        $seance->save();

        $this->mettreAJourSuivi($entree, $seance, (bool) ($donnees['livre_termine'] ?? false));

        return $seance;
    }

    private function deduirePages(SeanceLecture $seance, LivreBibliotheque $entree): void
    {
        $pages = $entree->livre->nombre_pages;

        if ($pages !== null && $seance->page_fin !== null && $seance->page_fin > $pages) {
            throw ValidationException::withMessages(['page_fin' => "Ce livre compte {$pages} pages."]);
        }

        if ($seance->page_debut !== null && $seance->page_fin !== null) {
            if ($seance->page_fin < $seance->page_debut) {
                throw ValidationException::withMessages(['page_fin' => 'La page de fin doit suivre la page de début.']);
            }

            $seance->pages_lues = $seance->page_fin - $seance->page_debut;
        }

        if (! isset($seance->pages_lues)) {
            throw ValidationException::withMessages([
                'pages_lues' => 'Indiquez le nombre de pages lues, ou les pages de début et de fin.',
            ]);
        }
    }

    private function deduireDuree(SeanceLecture $seance): void
    {
        if ($seance->heure_debut !== null && $seance->heure_fin !== null) {
            $debut = $this->minutes($seance->heure_debut);
            $fin = $this->minutes($seance->heure_fin);

            if ($debut === $fin) {
                throw ValidationException::withMessages(['heure_fin' => 'L’heure de fin doit différer de l’heure de début.']);
            }

            $seance->duree_minutes = ($fin - $debut + 1440) % 1440;
        }

        if (! isset($seance->duree_minutes)) {
            throw ValidationException::withMessages([
                'duree_minutes' => 'Indiquez la durée, ou les heures de début et de fin.',
            ]);
        }
    }

    private function mettreAJourSuivi(LivreBibliotheque $entree, SeanceLecture $seance, bool $termine): void
    {
        $jour = $seance->date_lecture->copy()->startOfDay();

        if ($seance->page_fin !== null && $seance->page_fin > $entree->page_actuelle) {
            $entree->page_actuelle = $seance->page_fin;
        }

        $moment = $this->moment($seance);
        if ($entree->derniere_lecture_le === null || $moment->gt($entree->derniere_lecture_le)) {
            $entree->derniere_lecture_le = $moment;
        }

        if (in_array($entree->statut, [StatutLecture::ALire, StatutLecture::EnPause, StatutLecture::Abandonne], true)) {
            $entree->statut = StatutLecture::EnCours;
        }

        if ($entree->commence_le === null || $entree->commence_le->gt($jour)) {
            $entree->commence_le = $jour;
        }

        if ($termine) {
            $entree->statut = StatutLecture::Termine;
            $entree->termine_le = $jour;
            $entree->page_actuelle = $entree->livre->nombre_pages ?? $entree->page_actuelle;
        } elseif ($entree->statut === StatutLecture::Termine && $entree->termine_le !== null && $entree->termine_le->lt($entree->commence_le)) {
            $entree->termine_le = $entree->commence_le;
        }

        $entree->save();
    }

    /** Date et heure de la séance : heure de fin, sinon de début, sinon maintenant (aujourd'hui) ou midi. */
    private function moment(SeanceLecture $seance): Carbon
    {
        $heure = $seance->heure_fin ?? $seance->heure_debut;
        $jour = $seance->date_lecture->copy();

        if ($heure !== null) {
            return $jour->setTimeFromTimeString($heure);
        }

        return $jour->isToday() ? now() : $jour->setTime(12, 0);
    }

    private function minutes(string $heure): int
    {
        [$h, $m] = array_map('intval', explode(':', $heure));

        return $h * 60 + $m;
    }
}
