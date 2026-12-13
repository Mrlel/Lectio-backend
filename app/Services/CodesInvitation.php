<?php

namespace App\Services;

/**
 * Codes d'invitation : 12 caractères d'un alphabet sans ambiguïté (ni I, O,
 * 0 ni 1), soit 32^12 ≈ 10^18 possibilités ; avec la limite de 10 essais
 * par minute, un code ne se devine pas. Affichés par groupes de 4 :
 * « K7QM-2XRD-H9WB ». Seule l'empreinte SHA-256 est stockée.
 */
class CodesInvitation
{
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    private const LONGUEUR = 12;

    public function generer(): string
    {
        $code = '';
        for ($i = 0; $i < self::LONGUEUR; $i++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $code;
    }

    /** Majuscules, sans tirets ni espaces : « k7qm 2xrd-h9wb » → « K7QM2XRDH9WB ». */
    public function normaliser(string $saisie): string
    {
        return (string) preg_replace('/[^A-Z0-9]/', '', strtoupper($saisie));
    }

    public function hacher(string $code): string
    {
        return hash('sha256', $this->normaliser($code));
    }

    public function formater(string $code): string
    {
        return implode('-', str_split($this->normaliser($code), 4));
    }

    public function estBienForme(string $saisie): bool
    {
        return strlen($this->normaliser($saisie)) === self::LONGUEUR;
    }
}
