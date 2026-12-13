<?php

namespace App\Enums;

enum StatutMot: string
{
    case Nouveau = 'nouveau';
    case EnApprentissage = 'en_apprentissage';
    case Maitrise = 'maitrise';
}
