<?php

namespace App\Http\Requests\Bibliotheque;

use App\Enums\FormatLivre;
use App\Enums\RoleAuteur;
use App\Enums\StatutLecture;
use App\Rules\IsbnValide;
use Illuminate\Validation\Rule;

/** Règles de validation partagées entre l'ajout et la modification d'un livre. */
trait ReglesLivre
{
    /**
     * Fiche bibliographique (catalogue global).
     *
     * @return array<string, mixed>
     */
    protected function reglesFiche(string $prefixe = '', bool $partiel = false): array
    {
        $requis = $partiel ? 'sometimes' : 'required';
        $anneeMax = (int) now()->year + 1;

        return [
            "{$prefixe}titre" => [$requis, 'string', 'min:1', 'max:255'],
            "{$prefixe}sous_titre" => ['sometimes', 'nullable', 'string', 'max:255'],
            "{$prefixe}description" => ['sometimes', 'nullable', 'string', 'max:5000'],
            "{$prefixe}isbn" => ['sometimes', 'nullable', 'string', 'max:20', new IsbnValide],
            "{$prefixe}editeur" => ['sometimes', 'nullable', 'string', 'max:150'],
            "{$prefixe}annee_publication" => ['sometimes', 'nullable', 'integer', 'between:-3000,'.$anneeMax],
            "{$prefixe}langue" => ['sometimes', 'nullable', 'string', 'regex:/^[a-z]{2,3}$/'],
            "{$prefixe}nombre_pages" => ['sometimes', 'nullable', 'integer', 'between:1,20000'],
            "{$prefixe}categorie_id" => ['sometimes', 'nullable', 'integer', Rule::exists('categories', 'id')->where('active', true)],
            "{$prefixe}genres" => ['sometimes', 'array', 'max:5'],
            "{$prefixe}genres.*" => ['integer', 'distinct', Rule::exists('genres', 'id')->where('active', true)],
            "{$prefixe}auteurs" => [$requis, 'array', 'min:1', 'max:10'],
            "{$prefixe}auteurs.*" => ['array:nom,role'],
            "{$prefixe}auteurs.*.nom" => ['required', 'string', 'min:2', 'max:150'],
            "{$prefixe}auteurs.*.role" => ['nullable', Rule::enum(RoleAuteur::class)],
        ];
    }

    /**
     * Suivi personnel de lecture.
     *
     * @return array<string, mixed>
     */
    protected function reglesSuivi(bool $partiel = false): array
    {
        $requis = $partiel ? 'sometimes' : 'required';

        return [
            'statut' => [$requis, Rule::enum(StatutLecture::class)],
            'format' => [$requis, Rule::enum(FormatLivre::class)],
            'page_actuelle' => ['sometimes', 'integer', 'between:0,20000'],
            'commence_le' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'termine_le' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'appreciation' => ['sometimes', 'nullable', 'integer', 'between:1,5'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function libellesLivre(string $prefixe = ''): array
    {
        return [
            "{$prefixe}titre" => 'titre',
            "{$prefixe}sous_titre" => 'sous-titre',
            "{$prefixe}isbn" => 'ISBN',
            "{$prefixe}editeur" => 'éditeur',
            "{$prefixe}annee_publication" => 'année de publication',
            "{$prefixe}nombre_pages" => 'nombre de pages',
            "{$prefixe}categorie_id" => 'catégorie',
            "{$prefixe}auteurs" => 'auteurs',
            "{$prefixe}auteurs.*.nom" => 'nom de l’auteur',
            'page_actuelle' => 'page actuelle',
            'commence_le' => 'date de début',
            'termine_le' => 'date de fin',
            'appreciation' => 'appréciation',
        ];
    }
}
