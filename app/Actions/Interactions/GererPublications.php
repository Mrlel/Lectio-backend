<?php

namespace App\Actions\Interactions;

use App\Enums\StatutPublication;
use App\Enums\TypePublication;
use App\Enums\VisibiliteNote;
use App\Models\Citation;
use App\Models\LivreBibliotheque;
use App\Models\NoteLecture;
use App\Models\Publication;
use App\Models\User;
use App\Services\Journaliseur;
use App\Support\Interactions\EspaceCourant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Publier, modifier, supprimer et modérer les publications de l'espace
 * courant (communauté active ou espace public).
 */
class GererPublications
{
    public function __construct(
        private readonly EspaceCourant $espace,
        private readonly Journaliseur $journal,
    ) {}

    /**
     * @param  array{type: string, contenu: string, livre_id?: string|null, note_lecture_id?: string|null, citation_id?: string|null, appreciation?: int|null}  $donnees
     */
    public function creer(User $auteur, array $donnees): Publication
    {
        $type = TypePublication::from($donnees['type']);
        $publication = new Publication(['type' => $type, 'contenu' => $donnees['contenu']]);
        $publication->forceFill(['user_id' => $auteur->id]);

        $this->rattacherContenu($publication, $auteur, $type, $donnees);

        $parametres = $this->espace->communaute()?->parametres;
        $avantModeration = $parametres?->moderation_prealable === true && ! $this->espace->peutModererPublications();
        $publication->statut = $avantModeration ? StatutPublication::EnAttente : StatutPublication::Publiee;
        $publication->save();

        return $publication;
    }

    /**
     * Le type et les éléments rattachés sont figés ; le texte et la note d'un avis changent.
     *
     * @param  array{contenu?: string, appreciation?: int|null}  $donnees
     */
    public function modifier(Publication $publication, array $donnees): Publication
    {
        if (array_key_exists('contenu', $donnees)) {
            $publication->contenu = $donnees['contenu'];
        }
        if ($publication->type === TypePublication::Avis && array_key_exists('appreciation', $donnees)) {
            $publication->appreciation = $donnees['appreciation'];
        }
        $publication->save();

        return $publication;
    }

    public function supprimer(Publication $publication, User $acteur): void
    {
        if ($publication->user_id !== $acteur->id) {
            $this->journaliser('publication.supprimee', $publication, $acteur);
        }
        $publication->delete();
    }

    public function approuver(Publication $publication, User $moderateur): Publication
    {
        $this->exigerStatut($publication, StatutPublication::EnAttente, 'Cette publication n’est pas en attente de validation.');

        return $this->changerStatut($publication, StatutPublication::Publiee, $moderateur, null, 'publication.approuvee');
    }

    public function masquer(Publication $publication, User $moderateur, ?string $motif): Publication
    {
        if ($publication->statut === StatutPublication::Masquee) {
            abort(409, 'Cette publication est déjà masquée.');
        }

        $publication->epinglee = false;

        return $this->changerStatut($publication, StatutPublication::Masquee, $moderateur, $motif, 'publication.masquee');
    }

    public function retablir(Publication $publication, User $moderateur): Publication
    {
        $this->exigerStatut($publication, StatutPublication::Masquee, 'Cette publication n’est pas masquée.');

        return $this->changerStatut($publication, StatutPublication::Publiee, $moderateur, null, 'publication.retablie');
    }

    public function epingler(Publication $publication, User $moderateur, bool $epinglee): Publication
    {
        if ($epinglee && $publication->statut !== StatutPublication::Publiee) {
            abort(409, 'Seule une publication visible peut être épinglée.');
        }

        $publication->epinglee = $epinglee;
        $publication->save();
        $this->journaliser($epinglee ? 'publication.epinglee' : 'publication.desepinglee', $publication, $moderateur);

        return $publication;
    }

    /**
     * Livre, note ou citation : toujours ceux de l'auteur, et une note ou
     * citation déjà visible dans l'espace où l'on publie (on ne divulgue pas
     * un contenu privé en le citant).
     *
     * @param  array<string, mixed>  $donnees
     */
    private function rattacherContenu(Publication $publication, User $auteur, TypePublication $type, array $donnees): void
    {
        $contenu = match ($type) {
            TypePublication::Note => $this->contenuPartage(NoteLecture::class, $auteur, $donnees['note_lecture_id'] ?? null, 'note_lecture_id', 'cette note'),
            TypePublication::Citation => $this->contenuPartage(Citation::class, $auteur, $donnees['citation_id'] ?? null, 'citation_id', 'cette citation'),
            default => null,
        };

        if ($contenu instanceof NoteLecture) {
            $publication->note_lecture_id = $contenu->id;
        } elseif ($contenu instanceof Citation) {
            $publication->citation_id = $contenu->id;
        }

        $livreId = $contenu?->getAttribute('livre_id') ?? ($donnees['livre_id'] ?? null);
        if ($livreId === null) {
            if ($type->exigeLivre()) {
                throw ValidationException::withMessages(['livre_id' => 'Choisissez le livre dont vous parlez.']);
            }

            return;
        }

        $entree = LivreBibliotheque::query()->with('livre')
            ->where('user_id', $auteur->id)->where('livre_id', $livreId)->first();
        if ($entree === null) {
            throw ValidationException::withMessages(['livre_id' => 'Choisissez un livre de votre bibliothèque.']);
        }

        $publication->livre_id = $entree->livre_id;
        if ($type === TypePublication::Avis) {
            $publication->appreciation = $donnees['appreciation'] ?? null;
        }
        if ($type === TypePublication::Progression) {
            $publication->page_atteinte = $entree->page_actuelle;
            $publication->pages_livre = $entree->livre->nombre_pages;
        }
    }

    /**
     * @param  class-string<NoteLecture|Citation>  $classe
     */
    private function contenuPartage(string $classe, User $auteur, mixed $id, string $champ, string $libelle): NoteLecture|Citation
    {
        $contenu = is_string($id) ? $classe::query()->where('user_id', $auteur->id)->find($id) : null;

        if ($contenu === null) {
            throw ValidationException::withMessages([$champ => "Choisissez {$libelle} parmi les vôtres."]);
        }

        $communaute = $this->espace->communaute();
        $visible = $contenu->visibilite === VisibiliteNote::Publique
            || ($communaute !== null && $contenu->visibilite === VisibiliteNote::Communaute && $contenu->communaute_id === $communaute->id);

        if (! $visible) {
            throw ValidationException::withMessages([$champ => $communaute === null
                ? "Rendez d’abord {$libelle} publique pour la partager ici."
                : "Partagez d’abord {$libelle} avec cette communauté, ou rendez-la publique."]);
        }

        return $contenu;
    }

    private function exigerStatut(Publication $publication, StatutPublication $attendu, string $message): void
    {
        if ($publication->statut !== $attendu) {
            abort(409, $message);
        }
    }

    private function changerStatut(Publication $publication, StatutPublication $statut, User $moderateur, ?string $motif, string $action): Publication
    {
        $publication->forceFill([
            'statut' => $statut,
            'moderee_par_id' => $moderateur->id,
            'moderee_le' => now(),
            'motif_moderation' => $motif,
        ])->save();
        $this->journaliser($action, $publication, $moderateur);

        return $publication;
    }

    private function journaliser(string $action, Model $cible, User $acteur): void
    {
        $this->journal->enregistrer($action, $cible, ['utilisateur_id' => (string) $cible->getAttribute('user_id')], $this->espace->communaute()?->id, $acteur);
    }
}
