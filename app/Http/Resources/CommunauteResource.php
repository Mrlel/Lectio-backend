<?php

namespace App\Http\Resources;

use App\Enums\PermissionCommunaute;
use App\Enums\StatutDemande;
use App\Models\Communaute;
use App\Models\DemandeAdhesion;
use App\Models\MembreCommunaute;
use App\Services\AutorisationsCommunaute;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Communauté vue par l'un de ses membres. Les permissions renvoyées servent
 * uniquement à adapter l'interface : le serveur les revérifie à chaque action.
 *
 * @mixin Communaute
 */
class CommunauteResource extends JsonResource
{
    public function __construct(Communaute $communaute, private readonly ?MembreCommunaute $membre = null)
    {
        parent::__construct($communaute);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $autorisations = app(AutorisationsCommunaute::class);

        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'nom' => $this->nom,
            'description' => $this->description,
            'image_url' => $this->imageUrl(),
            'visibilite' => $this->visibilite->value,
            'statut' => $this->statut->value,
            'nombre_membres' => $this->nombre_membres,
            'cree_le' => $this->created_at?->toIso8601String(),
            'mon_role' => $this->when($this->membre !== null, fn () => [
                'code' => $this->membre?->roleCommunaute()->value,
                'libelle' => $this->membre?->roleCommunaute()->libelle(),
            ]),
            // Inviter : permission du rôle, ou réglage « les membres peuvent inviter ».
            'peut_inviter' => $this->when($this->membre !== null, fn () => $this->membre !== null && (
                $autorisations->peut($this->membre, PermissionCommunaute::InviterMembres)
                || ($this->membre->estActif() && $this->resource->parametresDecouverte?->membres_peuvent_inviter === true)
            )),
            'demandes_en_attente' => $this->when(
                $this->membre !== null && $autorisations->peut($this->membre, PermissionCommunaute::GererDemandes),
                fn () => DemandeAdhesion::sansCloisonnement()
                    ->where('communaute_id', $this->id)
                    ->where('statut', StatutDemande::EnAttente)
                    ->count(),
            ),
            'mes_permissions' => $this->when($this->membre !== null, fn () => array_values(array_map(
                fn (PermissionCommunaute $permission) => $permission->value,
                array_filter(
                    PermissionCommunaute::cases(),
                    fn (PermissionCommunaute $permission) => $this->membre !== null && $autorisations->peut($this->membre, $permission),
                ),
            ))),
        ];
    }
}
