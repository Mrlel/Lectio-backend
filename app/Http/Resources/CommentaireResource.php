<?php

namespace App\Http\Resources;

use App\Models\Commentaire;
use App\Support\Interactions\ContexteInteractions;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

/**
 * @mixin Commentaire
 */
class CommentaireResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Commentaire $commentaire */
        $commentaire = $this->resource;
        $contexte = app(ContexteInteractions::class);
        $estAuteur = $contexte->estAuteur($commentaire);
        $moderateur = Gate::allows('moderer', Commentaire::class);
        // Masqué : le texte reste lisible pour son auteur et les modérateurs.
        $lisible = ! $commentaire->estMasque() || $estAuteur || $moderateur;

        return [
            'id' => $commentaire->id,
            'parent_id' => $commentaire->parent_id,
            'contenu' => $lisible ? $commentaire->contenu : null,
            'statut' => $commentaire->statut->value,
            'auteur' => $contexte->auteurVisible($commentaire) ? new ProfilPublicResource($commentaire->auteur) : null,
            'est_auteur' => $estAuteur,
            'reactions' => $contexte->reactions($commentaire),
            'actions' => [
                'modifier' => Gate::allows('modifier', $commentaire),
                'supprimer' => Gate::allows('supprimer', $commentaire),
                'moderer' => $moderateur,
                'interagir' => Gate::allows('interagir', $commentaire),
                'signaler' => Gate::allows('signaler', $commentaire),
            ],
            'reponses' => $this->when(
                $commentaire->relationLoaded('reponses'),
                fn () => CommentaireResource::collection($commentaire->reponses),
            ),
            'cree_le' => $commentaire->created_at->toIso8601String(),
            'modifie' => $commentaire->updated_at !== null && $commentaire->updated_at->gt($commentaire->created_at->addMinute()),
        ];
    }
}
