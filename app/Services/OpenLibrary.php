<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Pré-remplissage d'une fiche à partir de son ISBN grâce à Open Library
 * (service public gratuit, sans clé). Facultatif : désactivable par
 * configuration, et toute indisponibilité est sans conséquence — l'utilisateur
 * saisit alors la fiche lui-même. Seul l'ISBN est transmis.
 */
class OpenLibrary
{
    public function estActif(): bool
    {
        return (bool) config('services.open_library.actif', true);
    }

    /**
     * @return array{titre: string, sous_titre: string|null, auteurs: list<string>, editeur: string|null,
     *               annee_publication: int|null, nombre_pages: int|null, isbn: string}|null
     */
    public function rechercherIsbn(string $isbn13): ?array
    {
        if (! $this->estActif()) {
            return null;
        }

        /** @var array{titre: string, sous_titre: string|null, auteurs: list<string>, editeur: string|null, annee_publication: int|null, nombre_pages: int|null, isbn: string}|false $resultat */
        $resultat = Cache::remember("open-library:isbn:{$isbn13}", now()->addDay(), fn () => $this->interroger($isbn13) ?? false);

        return $resultat === false ? null : $resultat;
    }

    /**
     * @return array{titre: string, sous_titre: string|null, auteurs: list<string>, editeur: string|null,
     *               annee_publication: int|null, nombre_pages: int|null, isbn: string}|null
     */
    private function interroger(string $isbn13): ?array
    {
        try {
            $reponse = Http::baseUrl((string) config('services.open_library.url', 'https://openlibrary.org'))
                ->withUserAgent('Lectorum/1.0 (plateforme de carnets de lecture)')
                ->acceptJson()
                ->timeout(5)
                ->get('/api/books', ['bibkeys' => "ISBN:{$isbn13}", 'format' => 'json', 'jscmd' => 'data']);
        } catch (ConnectionException $exception) {
            Log::warning('Open Library injoignable', ['message' => $exception->getMessage()]);

            return null;
        }

        $donnees = $reponse->successful() ? $reponse->json("ISBN:{$isbn13}") : null;

        if (! is_array($donnees) || ! is_string($donnees['title'] ?? null)) {
            return null;
        }

        $auteurs = collect(is_array($donnees['authors'] ?? null) ? $donnees['authors'] : [])
            ->pluck('name')->filter(fn ($nom) => is_string($nom) && $nom !== '')
            ->map(fn (string $nom) => Str::limit(Str::squish($nom), 150, ''))
            ->unique()->take(10)->values()->all();

        $editeur = $donnees['publishers'][0]['name'] ?? null;
        $annee = preg_match('/\b(\d{4})\b/', (string) ($donnees['publish_date'] ?? ''), $correspondance) === 1
            ? (int) $correspondance[1] : null;
        $pages = $donnees['number_of_pages'] ?? null;

        return [
            'titre' => Str::limit(Str::squish($donnees['title']), 255, ''),
            'sous_titre' => is_string($donnees['subtitle'] ?? null) ? Str::limit(Str::squish($donnees['subtitle']), 255, '') : null,
            'auteurs' => $auteurs,
            'editeur' => is_string($editeur) ? Str::limit(Str::squish($editeur), 150, '') : null,
            'annee_publication' => $annee,
            'nombre_pages' => is_int($pages) && $pages > 0 && $pages <= 20000 ? $pages : null,
            'isbn' => $isbn13,
        ];
    }
}
