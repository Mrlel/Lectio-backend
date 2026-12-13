<?php

namespace App\Http\Resources;

use App\Models\InvitationCommunaute;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Invitation vue par les membres qui gèrent les invitations. Le code complet
 * n'apparaît qu'à la création (ajouté par le contrôleur).
 *
 * @mixin InvitationCommunaute
 */
class InvitationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'libelle' => $this->libelle,
            'code_fin' => $this->code_fin,
            'etat' => $this->etat(),
            'utilisations_max' => $this->utilisations_max,
            'nombre_utilisations' => $this->nombre_utilisations,
            'expire_le' => $this->expire_le?->toIso8601String(),
            'revoquee_le' => $this->revoquee_le?->toIso8601String(),
            'cree_le' => $this->created_at->toIso8601String(),
            'destinataire' => $this->whenLoaded('destinataire', fn () => $this->destinataire === null ? null : [
                'nom' => $this->destinataire->name,
                'pseudo' => $this->destinataire->pseudo,
            ]),
            'auteur' => $this->whenLoaded('auteur', fn () => $this->auteur === null ? null : [
                'nom' => $this->auteur->name,
            ]),
        ];
    }
}
