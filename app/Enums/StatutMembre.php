<?php

namespace App\Enums;

enum StatutMembre: string
{
    case Actif = 'actif';

    /** Exclu : la ligne est conservée pour empêcher une nouvelle adhésion. */
    case Exclu = 'exclu';
}
