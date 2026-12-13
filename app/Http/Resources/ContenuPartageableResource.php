<?php

namespace App\Http\Resources;

use App\Models\Auteur;
use App\Models\Citation;
use App\Models\NoteLecture;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Champs communs aux notes et citations. Ce qui relève de l'organisation
 * personnelle (séance, catégorie) n'est fourni qu'à l'auteur.
 *
 * @property NoteLecture|Citation $resource
 */
abstract class ContenuPartageableResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    protected function communs(Request $request): array
    {
        $contenu = $this->resource;
        $estAuteur = $contenu->user_id === $request->user()?->getAuthIdentifier();
        $communaute = $contenu->relationLoaded('communaute') ? $contenu->communaute : null;
        $livre = $contenu->livre;

        return [
            'id' => $contenu->id,
            'page' => $contenu->page,
            'visibilite' => $contenu->visibilite->value,
            'communaute' => $communaute !== null && ! $communaute->trashed()
                ? ['id' => $communaute->id, 'slug' => $communaute->slug, 'nom' => $communaute->nom]
                : null,
            'partagee_le' => $contenu->partagee_le?->toIso8601String(),
            'livre' => [
                'id' => $livre->id,
                'titre' => $livre->titre,
                'auteurs' => $livre->relationLoaded('auteurs')
                    ? $livre->auteurs->map(fn (Auteur $auteur) => $auteur->nom_complet)->values()
                    : [],
                'couverture_url' => $livre->couvertureUrl(),
            ],
            'seance' => $this->when($estAuteur, fn () => $contenu->seance_lecture_id === null || $contenu->seance === null ? null : [
                'id' => $contenu->seance->id,
                'date_lecture' => $contenu->seance->date_lecture->toDateString(),
            ]),
            'est_auteur' => $estAuteur,
            'auteur' => $this->when(! $estAuteur && $contenu->relationLoaded('auteur'), fn () => new ProfilPublicResource($contenu->auteur)),
            'cree_le' => $contenu->created_at?->toIso8601String(),
            'modifie_le' => $contenu->updated_at?->toIso8601String(),
        ];
    }
}
