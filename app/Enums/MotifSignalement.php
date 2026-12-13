<?php

namespace App\Enums;

enum MotifSignalement: string
{
    case Spam = 'spam';
    case Harcelement = 'harcelement';
    case Inapproprie = 'inapproprie';
    case DroitsAuteur = 'droits_auteur';
    case Autre = 'autre';

    public function libelle(): string
    {
        return match ($this) {
            self::Spam => 'Spam ou publicité',
            self::Harcelement => 'Harcèlement ou propos haineux',
            self::Inapproprie => 'Contenu inapproprié',
            self::DroitsAuteur => 'Atteinte aux droits d’auteur',
            self::Autre => 'Autre raison',
        };
    }
}
