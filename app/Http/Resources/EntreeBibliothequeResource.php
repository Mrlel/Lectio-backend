<?php

namespace App\Http\Resources;

use App\Models\LivreBibliotheque;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Livre de la bibliothèque personnelle. `peut_modifier_fiche` n'est calculé
 * que pour une fiche consultée seule (il coûte une requête) ; il ne sert qu'à
 * adapter l'interface, le serveur revérifie à chaque modification.
 *
 * @mixin LivreBibliotheque
 */
class EntreeBibliothequeResource extends JsonResource
{
    public function __construct(LivreBibliotheque $entree, private readonly ?bool $peutModifierFiche = null)
    {
        parent::__construct($entree);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'statut' => $this->statut->value,
            'format' => $this->format->value,
            'page_actuelle' => $this->page_actuelle,
            'progression' => $this->progression(),
            'commence_le' => $this->commence_le?->toDateString(),
            'termine_le' => $this->termine_le?->toDateString(),
            'appreciation' => $this->appreciation,
            'derniere_lecture_le' => $this->derniere_lecture_le?->toIso8601String(),
            'ajoute_le' => $this->created_at?->toIso8601String(),
            'livre' => new LivreResource($this->livre),
            'nombre_seances' => $this->when(
                array_key_exists('seances_count', $this->resource->getAttributes()),
                fn () => (int) $this->resource->getAttribute('seances_count'),
            ),
            'nombre_notes' => $this->when(
                array_key_exists('notes_count', $this->resource->getAttributes()),
                fn () => (int) $this->resource->getAttribute('notes_count'),
            ),
            'nombre_citations' => $this->when(
                array_key_exists('citations_count', $this->resource->getAttributes()),
                fn () => (int) $this->resource->getAttribute('citations_count'),
            ),
            'fichier' => $this->resource->donneesFichier(),
            'peut_modifier_fiche' => $this->when($this->peutModifierFiche !== null, $this->peutModifierFiche),
        ];
    }
}
