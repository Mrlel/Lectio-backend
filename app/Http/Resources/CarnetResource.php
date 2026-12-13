<?php

namespace App\Http\Resources;

use App\Models\CarnetLecture;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Carnet de lecture. L'auteur n'est décrit (profil public) que pour un
 * lecteur qui n'est pas lui : un membre de la communauté avec qui il est partagé.
 *
 * @mixin CarnetLecture
 */
class CarnetResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $estAuteur = $this->user_id === $request->user()?->getAuthIdentifier();
        $communaute = $this->relationLoaded('communaute') ? $this->communaute : null;

        return [
            'id' => $this->id,
            'titre' => $this->titre,
            'description' => $this->description,
            'couleur' => $this->couleur,
            'visibilite' => $this->visibilite->value,
            'communaute' => $communaute !== null && ! $communaute->trashed()
                ? ['id' => $communaute->id, 'slug' => $communaute->slug, 'nom' => $communaute->nom]
                : null,
            'archive_le' => $this->archive_le?->toIso8601String(),
            'statistiques' => $this->when(array_key_exists('seances_count', $this->resource->getAttributes()), fn () => [
                'seances' => (int) $this->resource->getAttribute('seances_count'),
                'pages' => (int) $this->resource->getAttribute('seances_sum_pages_lues'),
                'minutes' => (int) $this->resource->getAttribute('seances_sum_duree_minutes'),
            ]),
            'est_auteur' => $estAuteur,
            'auteur' => $this->when(! $estAuteur && $this->relationLoaded('auteur'), fn () => new ProfilPublicResource($this->auteur)),
            'cree_le' => $this->created_at?->toIso8601String(),
            'modifie_le' => $this->updated_at?->toIso8601String(),
        ];
    }
}
