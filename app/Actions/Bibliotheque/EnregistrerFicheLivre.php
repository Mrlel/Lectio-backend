<?php

namespace App\Actions\Bibliotheque;

use App\Enums\RoleAuteur;
use App\Models\Auteur;
use App\Models\Livre;
use App\Models\User;
use App\Services\Isbn;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

/**
 * Crée ou modifie une fiche du catalogue global, avec ses contributeurs et
 * ses genres. À appeler dans une transaction.
 *
 * @phpstan-type DonneesFiche array{
 *     titre?: string, sous_titre?: string|null, description?: string|null, isbn?: string|null,
 *     editeur?: string|null, annee_publication?: int|null, langue?: string|null,
 *     nombre_pages?: int|null, categorie_id?: int|null, genres?: list<int>,
 *     auteurs?: list<array{nom: string, role?: string|null}>
 * }
 */
class EnregistrerFicheLivre
{
    /**
     * Livre déjà catalogué sous cet ISBN (y compris retiré du catalogue, qui est alors rétabli).
     */
    public function trouverParIsbn(?string $isbn): ?Livre
    {
        $normalise = $isbn !== null ? Isbn::normaliser($isbn) : null;

        if ($normalise === null) {
            return null;
        }

        $livre = Livre::withTrashed()->where('isbn_13', $normalise['isbn_13'])->first();

        if ($livre?->trashed()) {
            $livre->restore();
        }

        return $livre;
    }

    /**
     * @param  DonneesFiche  $donnees
     */
    public function creer(User $createur, array $donnees): Livre
    {
        $livre = new Livre;
        $livre->forceFill(['cree_par_id' => $createur->id]);

        return $this->enregistrer($livre, $donnees, $createur);
    }

    /**
     * @param  DonneesFiche  $donnees
     */
    public function modifier(Livre $livre, array $donnees, User $auteurModification): Livre
    {
        return $this->enregistrer($livre, $donnees, $auteurModification);
    }

    /**
     * @param  DonneesFiche  $donnees
     */
    private function enregistrer(Livre $livre, array $donnees, User $utilisateur): Livre
    {
        $livre->fill(Arr::only($donnees, array_diff(Livre::CHAMPS_FICHE, ['isbn_13', 'isbn_10'])));

        if (array_key_exists('isbn', $donnees)) {
            $isbn = $donnees['isbn'] !== null ? Isbn::normaliser($donnees['isbn']) : null;
            $livre->forceFill([
                'isbn_13' => $isbn['isbn_13'] ?? null,
                'isbn_10' => $isbn['isbn_10'] ?? null,
            ]);
        }

        try {
            $livre->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'isbn' => 'Un autre livre du catalogue porte déjà cet ISBN.',
            ]);
        }

        if (array_key_exists('auteurs', $donnees)) {
            $this->synchroniserAuteurs($livre, $donnees['auteurs'], $utilisateur);
        }

        if (array_key_exists('genres', $donnees)) {
            $livre->genres()->sync(array_values(array_unique($donnees['genres'])));
        }

        return $livre;
    }

    /**
     * @param  list<array{nom: string, role?: string|null}>  $contributeurs
     */
    private function synchroniserAuteurs(Livre $livre, array $contributeurs, User $utilisateur): void
    {
        $liens = [];

        foreach ($contributeurs as $position => $contributeur) {
            $auteur = $this->auteurNomme($contributeur['nom'], $utilisateur);
            $role = $contributeur['role'] ?? RoleAuteur::Auteur->value;

            // Un même nom saisi deux fois avec le même rôle n'est enregistré qu'une fois.
            $liens[$auteur->id.'|'.$role] ??= ['auteur_id' => $auteur->id, 'role' => $role, 'ordre' => $position];
        }

        $livre->auteurs()->detach();
        foreach ($liens as $lien) {
            $livre->auteurs()->attach($lien['auteur_id'], ['role' => $lien['role'], 'ordre' => $lien['ordre']]);
        }
    }

    /** Retrouve l'auteur (comparaison insensible à la casse et aux accents) ou le crée. */
    private function auteurNomme(string $nom, User $utilisateur): Auteur
    {
        $nom = Auteur::nettoyerNom($nom);
        $existant = Auteur::query()->where('nom_complet', $nom)->first();

        if ($existant !== null) {
            return $existant;
        }

        $auteur = new Auteur(['nom_complet' => $nom, 'nom_tri' => Auteur::nomDeTri($nom)]);
        $auteur->forceFill(['cree_par_id' => $utilisateur->id]);

        try {
            $auteur->save();
        } catch (UniqueConstraintViolationException) {
            // Créé au même instant par une autre requête.
            return Auteur::query()->where('nom_complet', $nom)->firstOrFail();
        }

        return $auteur;
    }
}
