<?php

namespace App\Enums;

/** Contribution d'une personne à un ouvrage (table pivot auteur_livre). */
enum RoleAuteur: string
{
    case Auteur = 'auteur';
    case Traducteur = 'traducteur';
    case Illustrateur = 'illustrateur';
    case Prefacier = 'prefacier';

    public function libelle(): string
    {
        return match ($this) {
            self::Auteur => 'Auteur',
            self::Traducteur => 'Traducteur',
            self::Illustrateur => 'Illustrateur',
            self::Prefacier => 'Préfacier',
        };
    }
}
