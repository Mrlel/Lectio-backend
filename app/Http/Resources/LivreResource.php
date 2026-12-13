<?php

namespace App\Http\Resources;

use App\Enums\RoleAuteur;
use App\Models\Auteur;
use App\Models\Genre;
use App\Models\Livre;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Fiche du catalogue global. `mon_entree_id` (identifiant de l'entrée dans
 * la bibliothèque de l'utilisateur) n'est présent que s'il a été sélectionné.
 *
 * @mixin Livre
 */
class LivreResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $attributs = $this->resource->getAttributes();

        return [
            'id' => $this->id,
            'titre' => $this->titre,
            'sous_titre' => $this->sous_titre,
            'description' => $this->description,
            'isbn_13' => $this->isbn_13,
            'isbn_10' => $this->isbn_10,
            'editeur' => $this->editeur,
            'annee_publication' => $this->annee_publication,
            'langue' => $this->langue,
            'nombre_pages' => $this->nombre_pages,
            'couverture_url' => $this->couvertureUrl(),
            'categorie' => $this->whenLoaded('categorie', fn () => $this->categorie !== null
                ? ['id' => $this->categorie->id, 'nom' => $this->categorie->nom]
                : null),
            'genres' => $this->whenLoaded('genres', fn () => $this->genres->map(fn (Genre $genre) => [
                'id' => $genre->id,
                'nom' => $genre->nom,
            ])->values()),
            'auteurs' => $this->whenLoaded('auteurs', fn () => $this->auteurs->map(fn (Auteur $auteur) => [
                'id' => $auteur->id,
                'nom_complet' => $auteur->nom_complet,
                'role' => $auteur->pivot->role ?? RoleAuteur::Auteur->value,
            ])->values()),
            'mon_entree_id' => $this->when(
                array_key_exists('mon_entree_id', $attributs),
                fn () => $attributs['mon_entree_id'],
            ),
        ];
    }
}
