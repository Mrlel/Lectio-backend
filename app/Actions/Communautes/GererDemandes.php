<?php

namespace App\Actions\Communautes;

use App\Enums\ModeAdhesion;
use App\Enums\StatutDemande;
use App\Enums\StatutMembre;
use App\Enums\VisibiliteCommunaute;
use App\Models\Communaute;
use App\Models\DemandeAdhesion;
use App\Models\MembreCommunaute;
use App\Models\User;
use App\Services\Journaliseur;
use App\Services\Notifications\NotificationsInteractions;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Demandes d'adhésion : envoi et annulation par le lecteur, acceptation ou
 * refus par un membre autorisé (permission « membres.gerer_demandes »).
 */
class GererDemandes
{
    public function __construct(
        private readonly Journaliseur $journal,
        private readonly AjouterMembre $ajout,
        private readonly NotificationsInteractions $notifications,
    ) {}

    public function demander(User $utilisateur, Communaute $communaute, ?string $message): DemandeAdhesion
    {
        // Seules les communautés publiques, actives et ouvertes aux demandes en reçoivent.
        if ($communaute->visibilite !== VisibiliteCommunaute::Publique || ! $communaute->estActive()) {
            throw new NotFoundHttpException;
        }
        if ($communaute->parametresDecouverte?->mode_adhesion !== ModeAdhesion::SurDemande) {
            throw new AccessDeniedHttpException('Cette communauté n’accepte de nouveaux membres que sur invitation.');
        }

        $adhesion = MembreCommunaute::sansCloisonnement()
            ->where('communaute_id', $communaute->id)->where('user_id', $utilisateur->id)->first();
        if ($adhesion?->statut === StatutMembre::Exclu) {
            throw new AccessDeniedHttpException('Vous ne pouvez pas rejoindre cette communauté.');
        }
        if ($adhesion !== null) {
            throw new ConflictHttpException('Vous êtes déjà membre de cette communauté.');
        }

        $demande = new DemandeAdhesion(['message' => $message]);
        $demande->forceFill([
            'communaute_id' => $communaute->id,
            'user_id' => $utilisateur->id,
            'statut' => StatutDemande::EnAttente,
        ]);

        try {
            $demande->save();
        } catch (UniqueConstraintViolationException) {
            throw new ConflictHttpException('Votre demande est déjà en attente.');
        }

        $this->journal->enregistrer('demande.envoyee', $demande, [], $communaute->id, $utilisateur);
        $this->notifications->apresDemande($communaute, $utilisateur);

        return $demande;
    }

    public function annuler(User $utilisateur, DemandeAdhesion $demande): void
    {
        if ($demande->user_id !== $utilisateur->id) {
            throw new NotFoundHttpException;
        }
        if (! $demande->estEnAttente()) {
            throw new ConflictHttpException('Cette demande a déjà été traitée.');
        }

        $demande->forceFill(['statut' => StatutDemande::Annulee])->save();
    }

    public function accepter(MembreCommunaute $acteur, DemandeAdhesion $demande): MembreCommunaute
    {
        return DB::transaction(function () use ($acteur, $demande) {
            $demande = $this->verrouiller($demande);
            $communaute = Communaute::query()->findOrFail($demande->communaute_id);
            $utilisateur = User::query()->findOrFail($demande->user_id);

            $demande->forceFill([
                'statut' => StatutDemande::Acceptee,
                'traitee_par_id' => $acteur->user_id,
                'traitee_le' => now(),
            ])->save();

            [$membre] = $this->ajout->executer($communaute, $utilisateur, $acteur->user_id);
            $this->journal->enregistrer('demande.acceptee', $demande, [], $communaute->id);
            $this->notifications->apresAcceptation($communaute, $utilisateur->id, User::query()->findOrFail($acteur->user_id));

            return $membre;
        });
    }

    public function refuser(MembreCommunaute $acteur, DemandeAdhesion $demande, ?string $motif): DemandeAdhesion
    {
        return DB::transaction(function () use ($acteur, $demande, $motif) {
            $demande = $this->verrouiller($demande);
            $demande->forceFill([
                'statut' => StatutDemande::Refusee,
                'traitee_par_id' => $acteur->user_id,
                'traitee_le' => now(),
                'motif_refus' => $motif,
            ])->save();

            $this->journal->enregistrer('demande.refusee', $demande, [], $demande->communaute_id);

            return $demande;
        });
    }

    /** Deux responsables qui traitent la même demande : le second reçoit un 409. */
    private function verrouiller(DemandeAdhesion $demande): DemandeAdhesion
    {
        $demande = DemandeAdhesion::query()->lockForUpdate()->findOrFail($demande->id);

        if (! $demande->estEnAttente()) {
            throw new ConflictHttpException('Cette demande a déjà été traitée.');
        }

        return $demande;
    }
}
