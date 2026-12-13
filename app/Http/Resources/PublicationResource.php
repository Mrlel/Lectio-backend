<?php

namespace App\Http\Resources;

use App\Enums\StatutPublication;
use App\Models\Auteur;
use App\Models\Publication;
use App\Support\Interactions\ContexteInteractions;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

/**
 * @mixin Publication
 */
class PublicationResource extends JsonResource
{
    /** Liste hors espace (favoris) : pas d'actions calculées dans un autre contexte. */
    public bool $avecActions = true;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Publication $publication */
        $publication = $this->resource;
        $contexte = app(ContexteInteractions::class);
        $estAuteur = $contexte->estAuteur($publication);
        $moderateur = $this->avecActions && Gate::allows('moderer', Publication::class);

        return [
            'id' => $publication->id,
            'type' => $publication->type->value,
            'contenu' => $publication->contenu,
            'statut' => $publication->statut->value,
            'epinglee' => $publication->epinglee,
            'appreciation' => $publication->appreciation,
            'progression' => $publication->page_atteinte === null ? null : [
                'page' => $publication->page_atteinte,
                'total' => $publication->pages_livre,
                'pourcentage' => $publication->pages_livre
                    ? min(100, (int) round($publication->page_atteinte / $publication->pages_livre * 100))
                    : null,
            ],
            'livre' => $publication->livre === null ? null : [
                'id' => $publication->livre->id,
                'titre' => $publication->livre->titre,
                'auteurs' => $publication->livre->relationLoaded('auteurs')
                    ? $publication->livre->auteurs->map(fn (Auteur $auteur) => $auteur->nom_complet)->values()
                    : [],
                'couverture_url' => $publication->livre->couvertureUrl(),
            ],
            'note' => $contexte->contenuCiteVisible($publication, $publication->note) ? [
                'id' => $publication->note?->id,
                'titre' => $publication->note?->titre,
                'contenu' => $publication->note?->contenu,
                'page' => $publication->note?->page,
            ] : null,
            'citation' => $contexte->contenuCiteVisible($publication, $publication->citation) ? [
                'id' => $publication->citation?->id,
                'texte' => $publication->citation?->texte,
                'attribution' => $publication->citation?->attribution,
                'page' => $publication->citation?->page,
            ] : null,
            'auteur' => $contexte->auteurVisible($publication) ? new ProfilPublicResource($publication->auteur) : null,
            'est_auteur' => $estAuteur,
            'reactions' => $contexte->reactions($publication),
            'nombre_commentaires' => $publication->nombre_commentaires,
            'en_favori' => $contexte->enFavori($publication),
            // Raison du masquage : pour l'auteur et les modérateurs seulement.
            'moderation' => $publication->statut !== StatutPublication::Publiee && ($estAuteur || $moderateur) ? [
                'motif' => $publication->motif_moderation,
                'le' => $publication->moderee_le?->toIso8601String(),
            ] : null,
            'communaute' => $publication->communaute_id === null || ! $publication->relationLoaded('communaute') ? null : [
                'slug' => $publication->communaute?->slug,
                'nom' => $publication->communaute?->nom,
            ],
            'actions' => [
                'modifier' => $this->avecActions && Gate::allows('modifier', $publication),
                'supprimer' => $this->avecActions && Gate::allows('supprimer', $publication),
                'moderer' => $moderateur,
                'epingler' => $this->avecActions && Gate::allows('epingler', Publication::class),
                'interagir' => $this->avecActions && Gate::allows('interagir', $publication),
                'signaler' => $this->avecActions && Gate::allows('signaler', $publication),
            ],
            'cree_le' => $publication->created_at->toIso8601String(),
            'modifie' => $publication->updated_at !== null && $publication->updated_at->gt($publication->created_at->addMinute()),
        ];
    }
}
