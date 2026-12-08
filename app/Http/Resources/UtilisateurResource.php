<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Représentation JSON de l'utilisateur connecté.
 *
 * @mixin User
 */
class UtilisateurResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nom' => $this->name,
            'email' => $this->email,
            'email_verifie' => $this->hasVerifiedEmail(),
            'cree_le' => $this->created_at?->toIso8601String(),
        ];
    }
}
