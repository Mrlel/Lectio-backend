<?php

namespace App\Enums;

enum NatureGrammaticale: string
{
    case Nom = 'nom';
    case Verbe = 'verbe';
    case Adjectif = 'adjectif';
    case Adverbe = 'adverbe';
    case Pronom = 'pronom';
    case Preposition = 'preposition';
    case Conjonction = 'conjonction';
    case Interjection = 'interjection';
    case Determinant = 'determinant';
    case Locution = 'locution';
    case Autre = 'autre';
}
