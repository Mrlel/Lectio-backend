<?php

namespace App\Enums;

enum VisibiliteCarnet: string
{
    /** Visible de son seul auteur. */
    case Prive = 'prive';

    /** Lisible par les membres actifs de la communauté choisie ; modifiable par l'auteur seul. */
    case Communaute = 'communaute';
}
