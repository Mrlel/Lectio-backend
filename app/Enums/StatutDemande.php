<?php

namespace App\Enums;

enum StatutDemande: string
{
    case EnAttente = 'en_attente';
    case Acceptee = 'acceptee';
    case Refusee = 'refusee';

    /** Retirée par son auteur, ou devenue sans objet (adhésion par invitation). */
    case Annulee = 'annulee';
}
