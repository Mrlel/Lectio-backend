<?php

namespace App\Actions\Bibliotheque;

use App\Enums\StatutLecture;
use App\Models\LivreBibliotheque;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

/**
 * Applique les champs de suivi personnel (statut, format, page, dates,
 * appréciation) et en déduit les valeurs cohérentes :
 *  - « en cours » sans date de début → commencé aujourd'hui ;
 *  - « terminé » → date de fin (aujourd'hui par défaut) et dernière page atteinte ;
 *  - date de fin uniquement pour un livre terminé ;
 *  - dernière activité de lecture mise à jour à chaque progression.
 * N'enregistre pas : l'appelant sauvegarde.
 */
class AppliquerSuiviLecture
{
    /**
     * @param  array<string, mixed>  $donnees
     */
    public function appliquer(LivreBibliotheque $entree, array $donnees): LivreBibliotheque
    {
        $pageAvant = $entree->page_actuelle;
        $statutAvant = $entree->exists ? $entree->statut : null;

        $entree->fill(Arr::only($donnees, LivreBibliotheque::CHAMPS_SUIVI));

        $aujourdhui = now()->startOfDay();
        $pages = $entree->livre->nombre_pages;

        if ($entree->statut === StatutLecture::EnCours && $entree->commence_le === null) {
            $entree->commence_le = $aujourdhui;
        }

        if ($entree->statut === StatutLecture::Termine) {
            $entree->termine_le ??= $aujourdhui;
            if ($pages !== null && ! array_key_exists('page_actuelle', $donnees)) {
                $entree->page_actuelle = $pages;
            }
        } else {
            $entree->termine_le = null;
        }

        if ($pages !== null && $entree->page_actuelle > $pages) {
            throw ValidationException::withMessages([
                'page_actuelle' => "Ce livre compte {$pages} pages.",
            ]);
        }

        if ($entree->commence_le !== null && $entree->termine_le !== null && $entree->termine_le->lt($entree->commence_le)) {
            throw ValidationException::withMessages([
                'termine_le' => 'La date de fin ne peut pas précéder la date de début.',
            ]);
        }

        $aProgresse = $entree->page_actuelle !== $pageAvant
            || ($entree->statut !== $statutAvant && in_array($entree->statut, [StatutLecture::EnCours, StatutLecture::Termine], true));

        if ($aProgresse) {
            $entree->derniere_lecture_le = now();
        }

        return $entree;
    }
}
