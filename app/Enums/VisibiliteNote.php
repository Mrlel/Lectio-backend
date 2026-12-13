<?php

namespace App\Enums;

/** Une note ou une citation est privée par défaut ; la rendre publique est un choix explicite. */
enum VisibiliteNote: string
{
    case Privee = 'privee';
    case Communaute = 'communaute';
    case Publique = 'publique';
}
