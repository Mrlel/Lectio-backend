<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Profil complet de l'utilisateur connecté (jamais exposé à d'autres utilisateurs).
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
            'pseudo' => $this->pseudo,
            'email' => $this->email,
            'email_verifie' => $this->hasVerifiedEmail(),
            'biographie' => $this->biographie,
            'photo_url' => $this->photoUrl(),
            'langue' => $this->langue,
            'fuseau_horaire' => $this->fuseau_horaire,
            'est_super_admin' => $this->estSuperAdmin(),
            'cree_le' => $this->created_at?->toIso8601String(),
        ];
    }
}
