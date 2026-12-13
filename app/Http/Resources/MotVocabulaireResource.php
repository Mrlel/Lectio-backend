<?php

namespace App\Http\Resources;

use App\Models\MotVocabulaire;
use App\Models\SeanceLecture;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MotVocabulaire
 */
class MotVocabulaireResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var MotVocabulaire $mot */
        $mot = $this->resource;
        $livre = $mot->livre_id !== null && $mot->relationLoaded('livre') ? $mot->livre : null;

        return [
            'id' => $mot->id,
            'mot' => $mot->mot,
            'definition' => $mot->definition,
            'nature_grammaticale' => $mot->nature_grammaticale->value,
            'exemple' => $mot->exemple,
            'synonymes' => $mot->synonymes ?? [],
            'antonymes' => $mot->antonymes ?? [],
            'livre' => $livre === null ? null : ['id' => $livre->id, 'titre' => $livre->titre, 'couverture_url' => $livre->couvertureUrl()],
            'page' => $mot->page,
            'statut' => $mot->statut->value,
            'niveau_maitrise' => $mot->niveau_maitrise,
            'nombre_revisions' => $mot->nombre_revisions,
            'prochaine_revision_le' => $mot->prochaine_revision_le?->toIso8601String(),
            'a_revoir' => $mot->estARevoir(),
            'maitrise_le' => $mot->maitrise_le?->toIso8601String(),
            'seances' => $this->whenLoaded('seances', fn () => $mot->seances
                ->map(fn (SeanceLecture $seance) => ['id' => $seance->id, 'date_lecture' => $seance->date_lecture->toDateString()])
                ->values()),
            'ajoute_le' => $mot->created_at?->toIso8601String(),
            'modifie_le' => $mot->updated_at?->toIso8601String(),
        ];
    }
}
