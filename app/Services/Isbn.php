<?php

namespace App\Services;

/**
 * Normalisation et contrôle des ISBN (clé de contrôle comprise).
 * Toute fiche est indexée par son ISBN-13 ; l'ISBN-10 saisi est conservé.
 */
class Isbn
{
    /** Retire tirets et espaces, met le « x » final en majuscule. */
    public static function nettoyer(string $saisie): string
    {
        return strtoupper((string) preg_replace('/[\s\-‐‑–]/u', '', trim($saisie)));
    }

    public static function estValide(string $saisie): bool
    {
        $isbn = self::nettoyer($saisie);

        return match (strlen($isbn)) {
            10 => self::isbn10Valide($isbn),
            13 => self::isbn13Valide($isbn),
            default => false,
        };
    }

    /**
     * @return array{isbn_13: string, isbn_10: string|null}|null
     */
    public static function normaliser(string $saisie): ?array
    {
        $isbn = self::nettoyer($saisie);

        if (! self::estValide($isbn)) {
            return null;
        }

        if (strlen($isbn) === 10) {
            return ['isbn_13' => self::versIsbn13($isbn), 'isbn_10' => $isbn];
        }

        return ['isbn_13' => $isbn, 'isbn_10' => self::versIsbn10($isbn)];
    }

    private static function isbn10Valide(string $isbn): bool
    {
        if (preg_match('/^\d{9}[\dX]$/', $isbn) !== 1) {
            return false;
        }

        $somme = 0;
        for ($i = 0; $i < 10; $i++) {
            $chiffre = $isbn[$i] === 'X' ? 10 : (int) $isbn[$i];
            $somme += $chiffre * (10 - $i);
        }

        return $somme % 11 === 0;
    }

    private static function isbn13Valide(string $isbn): bool
    {
        if (preg_match('/^97[89]\d{10}$/', $isbn) !== 1) {
            return false;
        }

        return self::cle13(substr($isbn, 0, 12)) === (int) $isbn[12];
    }

    private static function cle13(string $douze): int
    {
        $somme = 0;
        for ($i = 0; $i < 12; $i++) {
            $somme += (int) $douze[$i] * ($i % 2 === 0 ? 1 : 3);
        }

        return (10 - $somme % 10) % 10;
    }

    private static function versIsbn13(string $isbn10): string
    {
        $douze = '978'.substr($isbn10, 0, 9);

        return $douze.self::cle13($douze);
    }

    /** Seuls les ISBN-13 en 978 ont un équivalent ISBN-10. */
    private static function versIsbn10(string $isbn13): ?string
    {
        if (! str_starts_with($isbn13, '978')) {
            return null;
        }

        $neuf = substr($isbn13, 3, 9);
        $somme = 0;
        for ($i = 0; $i < 9; $i++) {
            $somme += (int) $neuf[$i] * (10 - $i);
        }
        $cle = (11 - $somme % 11) % 11;

        return $neuf.($cle === 10 ? 'X' : (string) $cle);
    }
}
