<?php

namespace App\Http\Resources;

use App\Models\Auteur;
use App\Models\SeanceLecture;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Séance de lecture. `entree_id` (livre de la bibliothèque) n'est fourni
 * qu'à l'auteur : pour un lecteur d'un carnet partagé, il ne mène nulle part.
 *
 * @mixin SeanceLecture
 */
class SeanceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $estAuteur = $this->user_id === $request->user()?->getAuthIdentifier();
        $livre = $this->entree->livre;

        return [
            'id' => $this->id,
            'date_lecture' => $this->date_lecture->toDateString(),
            'heure_debut' => $this->heure_debut !== null ? substr($this->heure_debut, 0, 5) : null,
            'heure_fin' => $this->heure_fin !== null ? substr($this->heure_fin, 0, 5) : null,
            'page_debut' => $this->page_debut,
            'page_fin' => $this->page_fin,
            'pages_lues' => $this->pages_lues,
            'duree_minutes' => $this->duree_minutes,
            'resume' => $this->resume,
            'ressenti' => $this->ressenti,
            'notes_complementaires' => $this->notes_complementaires,
            'carnet' => $this->whenLoaded('carnet', fn () => ['id' => $this->carnet->id, 'titre' => $this->carnet->titre]),
            'livre' => [
                'entree_id' => $this->when($estAuteur, $this->livre_bibliotheque_id),
                'id' => $livre->id,
                'titre' => $livre->titre,
                'auteurs' => $livre->auteurs->map(fn (Auteur $auteur) => [
                    'id' => $auteur->id,
                    'nom_complet' => $auteur->nom_complet,
                    'role' => $auteur->pivot->role ?? 'auteur',
                ])->values(),
                'couverture_url' => $livre->couvertureUrl(),
                'nombre_pages' => $livre->nombre_pages,
            ],
            'est_auteur' => $estAuteur,
            'cree_le' => $this->created_at?->toIso8601String(),
        ];
    }
}
