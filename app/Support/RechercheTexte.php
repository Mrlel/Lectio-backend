<?php

namespace App\Support;

/** Aides pour les recherches par motif (LIKE). */
final class RechercheTexte
{
    /** Motif « contient », caractères spéciaux de LIKE neutralisés. */
    public static function contient(string $saisie): string
    {
        return '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($saisie)).'%';
    }

    /** Motif « commence par ». */
    public static function commencePar(string $saisie): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($saisie)).'%';
    }
}
