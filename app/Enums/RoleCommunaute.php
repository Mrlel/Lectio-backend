<?php

namespace App\Enums;

/**
 * Rôles au sein d'une communauté, du plus élevé au plus bas.
 *
 * Le niveau sert à la règle hiérarchique : un membre n'agit que sur un
 * membre de niveau strictement inférieur et n'attribue qu'un rôle de niveau
 * strictement inférieur au sien.
 */
enum RoleCommunaute: string
{
    case Proprietaire = 'proprietaire';
    case Administrateur = 'administrateur';
    case Moderateur = 'moderateur';
    case Membre = 'membre';

    public function niveau(): int
    {
        return match ($this) {
            self::Proprietaire => 100,
            self::Administrateur => 80,
            self::Moderateur => 50,
            self::Membre => 10,
        };
    }

    public function libelle(): string
    {
        return match ($this) {
            self::Proprietaire => 'Propriétaire',
            self::Administrateur => 'Administrateur',
            self::Moderateur => 'Modérateur',
            self::Membre => 'Membre',
        };
    }

    public function estSuperieurA(self $autre): bool
    {
        return $this->niveau() > $autre->niveau();
    }

    /**
     * Rôles attribuables par l'administration d'une communauté (jamais propriétaire :
     * la propriété ne se donne que par transfert).
     *
     * @return list<self>
     */
    public static function attribuables(): array
    {
        return [self::Administrateur, self::Moderateur, self::Membre];
    }
}
