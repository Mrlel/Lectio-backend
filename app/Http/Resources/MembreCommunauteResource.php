<?php

namespace App\Http\Resources;

use App\Models\MembreCommunaute;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

/**
 * Membre d'une communauté, vu par un autre membre.
 *
 * @mixin MembreCommunaute
 */
class MembreCommunauteResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $role = $this->roleCommunaute();

        return [
            'id' => $this->id,
            'utilisateur' => new ProfilPublicResource($this->utilisateur),
            'role' => ['code' => $role->value, 'libelle' => $role->libelle(), 'niveau' => $role->niveau()],
            'rejoint_le' => $this->rejoint_le->toIso8601String(),
            'est_moi' => $this->user_id === $request->user()?->getAuthIdentifier(),
            'actions' => [
                'changer_role' => Gate::allows('changerRole', $this->resource),
                'exclure' => Gate::allows('exclure', $this->resource),
            ],
        ];
    }
}
