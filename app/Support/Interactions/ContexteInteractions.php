<?php

namespace App\Support\Interactions;

use App\Enums\StatutMembre;
use App\Enums\VisibiliteNote;
use App\Models\Citation;
use App\Models\Commentaire;
use App\Models\MembreCommunaute;
use App\Models\NoteLecture;
use App\Models\Publication;
use App\Models\Reaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Données d'affichage des publications et commentaires d'une réponse,
 * chargées en quelques requêtes groupées : réactions (par type et la mienne),
 * favoris, auteurs toujours membres. Instance liée à la requête (scoped).
 *
 * Les identifiants reçus proviennent de listes déjà autorisées : les requêtes
 * ici peuvent donc ignorer le cloisonnement sans rien exposer.
 */
class ContexteInteractions
{
    /** @var array<string, array<string, int>> */
    private array $compteurs = [];

    /** @var array<string, string> */
    private array $miennes = [];

    /** @var array<string, true> */
    private array $favoris = [];

    /** @var array<string, true> clé « communaute|utilisateur » */
    private array $membresActifs = [];

    private ?string $utilisateurId = null;

    /** Repart de zéro (nouvelle requête, ou nouvelle liste à présenter). */
    public function oublier(): void
    {
        $this->compteurs = $this->miennes = $this->favoris = $this->membresActifs = [];
        $this->utilisateurId = null;
    }

    /**
     * @param  iterable<Publication>  $publications
     */
    public function preparerPublications(iterable $publications, ?User $utilisateur): void
    {
        $this->oublier();
        $publications = collect($publications);
        $this->utilisateurId = $utilisateur?->id;
        $ids = $publications->pluck('id')->all();

        $this->chargerReactions(Reaction::PUBLICATION, $ids);
        $this->chargerMembres($publications->map(fn (Publication $p) => [$p->communaute_id, $p->user_id])->all());

        if ($utilisateur !== null && $ids !== []) {
            foreach (DB::table('favoris')->where('user_id', $utilisateur->id)->whereIn('publication_id', $ids)->pluck('publication_id') as $id) {
                $this->favoris[(string) $id] = true;
            }
        }
    }

    /**
     * @param  iterable<Commentaire>  $commentaires
     */
    public function preparerCommentaires(iterable $commentaires, ?User $utilisateur): void
    {
        $this->oublier();
        $commentaires = collect($commentaires);
        $this->utilisateurId = $utilisateur?->id;

        $this->chargerReactions(Reaction::COMMENTAIRE, $commentaires->pluck('id')->all());
        $this->chargerMembres($commentaires->map(fn (Commentaire $c) => [$c->communaute_id, $c->user_id])->all());
    }

    /**
     * @return array{total: int, par_type: array<string, int>, mienne: string|null}
     */
    public function reactions(Publication|Commentaire $cible): array
    {
        $cle = Reaction::typeDe($cible).':'.$cible->getKey();
        $parType = $this->compteurs[$cle] ?? [];

        return ['total' => array_sum($parType), 'par_type' => $parType, 'mienne' => $this->miennes[$cle] ?? null];
    }

    public function enFavori(Publication $publication): bool
    {
        return isset($this->favoris[$publication->id]);
    }

    /**
     * Dans une communauté, un auteur parti ou exclu devient « ancien membre » ;
     * dans l'espace public, l'auteur reste affiché.
     */
    public function auteurVisible(Publication|Commentaire $contenu): bool
    {
        $communaute = $contenu->getAttribute('communaute_id');

        return $communaute === null || isset($this->membresActifs[$communaute.'|'.$contenu->getAttribute('user_id')]);
    }

    /** Note ou citation citée : affichée tant qu'elle reste visible dans l'espace de la publication. */
    public function contenuCiteVisible(Publication $publication, NoteLecture|Citation|null $contenu): bool
    {
        if ($contenu === null) {
            return false;
        }

        return $contenu->visibilite === VisibiliteNote::Publique
            || ($publication->communaute_id !== null
                && $contenu->visibilite === VisibiliteNote::Communaute
                && $contenu->communaute_id === $publication->communaute_id);
    }

    public function estAuteur(Publication|Commentaire $contenu): bool
    {
        return $this->utilisateurId !== null && $contenu->getAttribute('user_id') === $this->utilisateurId;
    }

    /**
     * @param  list<string>  $ids
     */
    private function chargerReactions(string $type, array $ids): void
    {
        if ($ids === []) {
            return;
        }

        $lignes = Reaction::sansCloisonnement()
            ->where('cible_type', $type)->whereIn('cible_id', $ids)
            ->selectRaw('cible_id, type, COUNT(*) AS nombre')
            ->groupBy('cible_id', 'type')
            ->toBase()->get();
        foreach ($lignes as $ligne) {
            $this->compteurs["{$type}:{$ligne->cible_id}"][(string) $ligne->type] = (int) $ligne->nombre;
        }

        if ($this->utilisateurId !== null) {
            $miennes = Reaction::sansCloisonnement()
                ->where('user_id', $this->utilisateurId)
                ->where('cible_type', $type)->whereIn('cible_id', $ids)
                ->toBase()->pluck('type', 'cible_id');
            foreach ($miennes as $cibleId => $reaction) {
                $this->miennes["{$type}:{$cibleId}"] = (string) $reaction;
            }
        }
    }

    /**
     * @param  array<int, array{0: string|null, 1: string}>  $paires
     */
    private function chargerMembres(array $paires): void
    {
        $communautes = array_values(array_unique(array_filter(array_column($paires, 0))));
        if ($communautes === []) {
            return;
        }

        MembreCommunaute::sansCloisonnement()
            ->whereIn('communaute_id', $communautes)
            ->whereIn('user_id', array_values(array_unique(array_column($paires, 1))))
            ->where('statut', StatutMembre::Actif)
            ->get(['communaute_id', 'user_id'])
            ->each(function (MembreCommunaute $membre) {
                $this->membresActifs[$membre->communaute_id.'|'.$membre->user_id] = true;
            });
    }
}
