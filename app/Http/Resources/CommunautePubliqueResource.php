<?php

namespace App\Http\Resources;

use App\Models\Communaute;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Fiche de présentation d'une communauté publique (découverte, non-membres).
 *
 * @mixin Communaute
 */
class CommunautePubliqueResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'nom' => $this->nom,
            'description' => $this->description,
            'image_url' => $this->imageUrl(),
            'visibilite' => $this->visibilite->value,
            'nombre_membres' => $this->nombre_membres,
            'cree_le' => $this->created_at?->toIso8601String(),
            'est_membre' => $this->when(array_key_exists('est_membre', $this->resource->getAttributes()), fn () => (bool) $this->resource->getAttribute('est_membre')),
            // « sur_demande » : on peut demander à rejoindre ; « sur_invitation » : invitation seulement.
            'mode_adhesion' => $this->whenLoaded('parametresDecouverte', fn () => $this->parametresDecouverte?->mode_adhesion->value),
            // Demande en attente de l'utilisateur connecté (chargée, filtrée, par le contrôleur).
            'ma_demande' => $this->whenLoaded('demandesAdhesion', function () {
                $demande = $this->demandesAdhesion->first();

                return $demande === null ? null : ['id' => $demande->id, 'cree_le' => $demande->created_at->toIso8601String()];
            }),
        ];
    }
}
