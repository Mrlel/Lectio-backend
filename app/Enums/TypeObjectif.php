<?php

namespace App\Enums;

/** Ce que mesure un objectif de lecture. */
enum TypeObjectif: string
{
    case Livres = 'livres';
    case Pages = 'pages';
    case Minutes = 'minutes';
    case Mots = 'mots';
    case Seances = 'seances';
}
