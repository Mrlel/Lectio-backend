<?php

namespace App\Actions\Interactions;

use App\Enums\MotifSignalement;
use App\Enums\StatutCommentaire;
use App\Enums\StatutPublication;
use App\Enums\StatutSignalement;
use App\Models\Commentaire;
use App\Models\Publication;
use App\Models\Reaction;
use App\Models\Signalement;
use App\Models\User;
use App\Services\Journaliseur;
use App\Support\Interactions\EspaceCourant;
use Illuminate\Support\Facades\DB;

/**
 * Signaler un contenu, puis le traiter : masquer le contenu (tous ses
 * signalements en attente passent à « traité ») ou le laisser visible
 * (« rejeté »). Le signaleur n'est jamais révélé à l'auteur du contenu.
 */
class GererSignalements
{
    public function __construct(
        private readonly EspaceCourant $espace,
        private readonly Journaliseur $journal,
    ) {}

    public function signaler(User $utilisateur, Publication|Commentaire $cible, MotifSignalement $motif, ?string $details): Signalement
    {
        $deja = Signalement::query()
            ->where('signale_par_id', $utilisateur->id)
            ->where('cible_type', Reaction::typeDe($cible))
            ->where('cible_id', $cible->getKey())
            ->exists();

        if ($deja) {
            abort(409, 'Vous avez déjà signalé ce contenu ; les modérateurs vont l’examiner.');
        }

        $signalement = new Signalement(['motif' => $motif, 'details' => $details]);
        $signalement->forceFill([
            'signale_par_id' => $utilisateur->id,
            'cible_type' => Reaction::typeDe($cible),
            'cible_id' => $cible->getKey(),
        ])->save();

        return $signalement;
    }

    /**
     * @param  'masquer'|'rejeter'  $decision
     */
    public function traiter(Signalement $signalement, User $moderateur, string $decision, ?string $commentaire): Signalement
    {
        return DB::transaction(function () use ($signalement, $moderateur, $decision, $commentaire) {
            $signalement = Signalement::query()->lockForUpdate()->findOrFail($signalement->id);
            if ($signalement->statut !== StatutSignalement::EnAttente) {
                abort(409, 'Ce signalement a déjà été traité.');
            }

            $cible = $this->cible($signalement);
            if ($decision === 'masquer' && $cible !== null) {
                $motif = $commentaire ?: $signalement->motif->libelle();
                $cible instanceof Publication
                    ? $cible->forceFill(['statut' => StatutPublication::Masquee, 'epinglee' => false, 'motif_moderation' => $motif])
                    : $cible->forceFill(['statut' => StatutCommentaire::Masque]);
                $cible->forceFill(['moderee_par_id' => $moderateur->id, 'moderee_le' => now()])->save();
            }

            // Une décision vaut pour tous les signalements en attente du même contenu.
            Signalement::query()
                ->where('cible_type', $signalement->cible_type)
                ->where('cible_id', $signalement->cible_id)
                ->where('statut', StatutSignalement::EnAttente)
                ->update([
                    'statut' => $decision === 'masquer' ? StatutSignalement::Traite : StatutSignalement::Rejete,
                    'traite_par_id' => $moderateur->id,
                    'traite_le' => now(),
                    'decision' => $commentaire,
                    'updated_at' => now(),
                ]);

            $this->journal->enregistrer(
                $decision === 'masquer' ? 'signalement.traite' : 'signalement.rejete',
                $signalement,
                ['utilisateur_id' => $cible?->getAttribute('user_id')],
                $this->espace->communaute()?->id,
                $moderateur,
            );

            return $signalement->refresh();
        });
    }

    /** Contenu signalé (null s'il a été supprimé entre-temps). */
    public function cible(Signalement $signalement): Publication|Commentaire|null
    {
        return $signalement->cible_type === Reaction::PUBLICATION
            ? Publication::query()->find($signalement->cible_id)
            : Commentaire::query()->find($signalement->cible_id);
    }
}
