<?php

namespace App\Enums;

enum TypeExercice: string
{
    /** Le mot, puis sa définition : l'utilisateur s'évalue. */
    case CarteMemoire = 'carte_memoire';
    /** Le mot : choisir sa définition parmi quatre. */
    case QcmDefinition = 'qcm_definition';
    /** La définition : choisir le mot parmi quatre. */
    case QcmMot = 'qcm_mot';
    /** La définition : écrire le mot. */
    case SaisieMot = 'saisie_mot';
    /** L'exemple, mot masqué : écrire le mot. */
    case PhraseACompleter = 'phrase_a_completer';

    public function estAutoEvalue(): bool
    {
        return $this === self::CarteMemoire;
    }

    public function estChoixMultiple(): bool
    {
        return $this === self::QcmDefinition || $this === self::QcmMot;
    }
}
