<?php

namespace App\Enums;

enum StatutCommunaute: string
{
    case Active = 'active';

    /** Fermée par son propriétaire : accessible au seul propriétaire, qui peut la rouvrir. */
    case Fermee = 'fermee';

    /** Suspendue par un super administrateur : inaccessible. */
    case Suspendue = 'suspendue';
}
