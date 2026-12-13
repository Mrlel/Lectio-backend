<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Informations d'un utilisateur visibles par les autres membres :
 * jamais d'adresse e-mail ni de donnée de compte.
 *
 * @mixin User
 */
class ProfilPublicResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nom' => $this->name,
            'pseudo' => $this->pseudo,
            'photo_url' => $this->photoUrl(),
        ];
    }
}
