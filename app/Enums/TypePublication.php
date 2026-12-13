<?php

namespace App\Enums;

enum TypePublication: string
{
    case Progression = 'progression';
    case Avis = 'avis';
    case Note = 'note';
    case Citation = 'citation';
    case Recommandation = 'recommandation';
    case Decouverte = 'decouverte';
    case Discussion = 'discussion';

    /** Types qui portent sur un livre de la bibliothèque de l'auteur. */
    public function exigeLivre(): bool
    {
        return in_array($this, [self::Progression, self::Avis, self::Recommandation], true);
    }
}
