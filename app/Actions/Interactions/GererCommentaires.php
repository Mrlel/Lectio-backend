<?php

namespace App\Actions\Interactions;

use App\Enums\StatutCommentaire;
use App\Models\Commentaire;
use App\Models\Publication;
use App\Models\User;
use App\Services\Journaliseur;
use App\Services\Notifications\NotificationsInteractions;
use App\Support\Interactions\EspaceCourant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Commentaires d'une publication : un seul niveau de réponses. Le compteur
 * `nombre_commentaires` de la publication suit les commentaires non supprimés.
 */
class GererCommentaires
{
    public function __construct(
        private readonly EspaceCourant $espace,
        private readonly Journaliseur $journal,
        private readonly NotificationsInteractions $notifications,
    ) {}

    public function ajouter(Publication $publication, User $auteur, string $contenu, ?string $parentId): Commentaire
    {
        $parent = null;
        if ($parentId !== null) {
            $parent = $publication->commentaires()->find($parentId);
            if ($parent === null || $parent->estMasque()) {
                throw ValidationException::withMessages(['parent_id' => 'Ce commentaire n’existe plus.']);
            }
            // Une réponse à une réponse rejoint le fil de son commentaire d'origine.
            $parent = $parent->parent_id !== null ? $parent->parent : $parent;
        }

        return DB::transaction(function () use ($publication, $auteur, $contenu, $parent) {
            $commentaire = new Commentaire(['contenu' => $contenu]);
            $commentaire->forceFill([
                'publication_id' => $publication->id,
                'user_id' => $auteur->id,
                'parent_id' => $parent?->id,
            ])->save();
            $publication->increment('nombre_commentaires');
            $this->notifications->apresCommentaire($publication, $commentaire, $parent, $auteur);

            return $commentaire;
        });
    }

    public function modifier(Commentaire $commentaire, string $contenu): Commentaire
    {
        $commentaire->contenu = $contenu;
        $commentaire->save();

        return $commentaire;
    }

    /** Supprimer un commentaire supprime aussi ses réponses. */
    public function supprimer(Commentaire $commentaire, User $acteur): void
    {
        DB::transaction(function () use ($commentaire, $acteur) {
            $reponses = $commentaire->reponses()->count();
            $commentaire->reponses()->delete();
            $commentaire->delete();
            $retires = $reponses + 1;
            Publication::query()->whereKey($commentaire->publication_id)->update([
                'nombre_commentaires' => DB::raw("GREATEST(CAST(nombre_commentaires AS SIGNED) - {$retires}, 0)"),
            ]);

            if ($commentaire->user_id !== $acteur->id) {
                $this->journaliser('commentaire.supprime', $commentaire, $acteur);
            }
        });
    }

    public function masquer(Commentaire $commentaire, User $moderateur, bool $masquer): Commentaire
    {
        if ($commentaire->estMasque() === $masquer) {
            abort(409, $masquer ? 'Ce commentaire est déjà masqué.' : 'Ce commentaire n’est pas masqué.');
        }

        $commentaire->forceFill([
            'statut' => $masquer ? StatutCommentaire::Masque : StatutCommentaire::Publie,
            'moderee_par_id' => $moderateur->id,
            'moderee_le' => now(),
        ])->save();
        $this->journaliser($masquer ? 'commentaire.masque' : 'commentaire.retabli', $commentaire, $moderateur);

        return $commentaire;
    }

    private function journaliser(string $action, Commentaire $commentaire, User $acteur): void
    {
        $this->journal->enregistrer($action, $commentaire, ['utilisateur_id' => $commentaire->user_id], $this->espace->communaute()?->id, $acteur);
    }
}
