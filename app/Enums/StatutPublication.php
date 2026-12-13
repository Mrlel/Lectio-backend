<?php

namespace App\Enums;

enum StatutPublication: string
{
    /** Modération préalable : visible de l'auteur et des modérateurs seulement. */
    case EnAttente = 'en_attente';
    case Publiee = 'publiee';
    /** Masquée par la modération : visible de l'auteur (avec le motif) et des modérateurs. */
    case Masquee = 'masquee';
}
