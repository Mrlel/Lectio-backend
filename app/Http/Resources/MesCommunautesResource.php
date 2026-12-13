<?php

namespace App\Http\Resources;

use App\Enums\RoleCommunaute;
use App\Models\Communaute;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Élément de la liste « Mes communautés » (communauté + rôle de l'utilisateur).
 *
 * @mixin Communaute
 */
class MesCommunautesResource extends JsonResource
{
    /** @var array<int, string>|null */
    private static ?array $codesRoles = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        self::$codesRoles ??= Role::query()->pluck('code', 'id')->all();

        /** @var object{role_id: int, rejoint_le: string} $pivot */
        $pivot = $this->resource->getRelation('pivot');
        $role = RoleCommunaute::from(self::$codesRoles[$pivot->role_id]);

        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'nom' => $this->nom,
            'description' => $this->description,
            'image_url' => $this->imageUrl(),
            'visibilite' => $this->visibilite->value,
            'statut' => $this->statut->value,
            'nombre_membres' => $this->nombre_membres,
            'mon_role' => ['code' => $role->value, 'libelle' => $role->libelle()],
            'rejoint_le' => $pivot->rejoint_le,
        ];
    }
}
