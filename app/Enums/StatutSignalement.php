<?php

namespace App\Enums;

enum StatutSignalement: string
{
    case EnAttente = 'en_attente';
    /** Le contenu a été masqué. */
    case Traite = 'traite';
    /** Le contenu reste visible. */
    case Rejete = 'rejete';
}
