<?php

namespace App\Http\Resources;

use App\Models\DemandeAdhesion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Demande d'adhésion. Les responsables voient le profil public du demandeur ;
 * le demandeur voit la communauté visée (« mes demandes »).
 *
 * @mixin DemandeAdhesion
 */
class DemandeAdhesionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'statut' => $this->statut->value,
            'message' => $this->message,
            'motif_refus' => $this->motif_refus,
            'cree_le' => $this->created_at->toIso8601String(),
            'traitee_le' => $this->traitee_le?->toIso8601String(),
            'utilisateur' => $this->whenLoaded('utilisateur', fn () => new ProfilPublicResource($this->utilisateur)),
            'communaute' => $this->whenLoaded('communaute', fn () => [
                'slug' => $this->communaute->slug,
                'nom' => $this->communaute->nom,
            ]),
        ];
    }
}
