<?php

namespace App\Enums;

/** Support sur lequel l'utilisateur lit le livre. */
enum FormatLivre: string
{
    case Papier = 'papier';
    case Numerique = 'numerique';
    case Audio = 'audio';

    public function libelle(): string
    {
        return match ($this) {
            self::Papier => 'Papier',
            self::Numerique => 'Numérique',
            self::Audio => 'Audio',
        };
    }
}
