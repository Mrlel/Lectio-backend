<?php

namespace App\Enums;

/** État de lecture d'un livre dans la bibliothèque personnelle. */
enum StatutLecture: string
{
    case ALire = 'a_lire';
    case EnCours = 'en_cours';
    case Termine = 'termine';
    case Abandonne = 'abandonne';
    case EnPause = 'en_pause';

    public function libelle(): string
    {
        return match ($this) {
            self::ALire => 'À lire',
            self::EnCours => 'En cours',
            self::Termine => 'Terminé',
            self::Abandonne => 'Abandonné',
            self::EnPause => 'En pause',
        };
    }
}
